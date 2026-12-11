<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

class PaymentRecorder
{
    public function __construct(private OrderStatusChanger $status) {}

    /**
     * @param array{amount:int|string, kind:string, method:string, paid_at?:string, note?:string} $d
     */
    public function record(Order $order, array $d, User $by): Payment
    {
        $d = Validator::make($d, [
            'amount' => ['required', 'integer', 'min:1', 'max:1000000'],
            'kind' => ['required', Rule::in(['deposit', 'balance', 'refund'])],
            'method' => ['required', 'string', 'max:40'],
            'paid_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($order, $d, $by) {
            // Serialise payments on this order so two at once can't both pass the refund check.
            $locked = Order::withMoney()->lockForUpdate()->findOrFail($order->id);
            if ($d['kind'] === 'refund' && (int) $d['amount'] > (int) $locked->paid) {
                throw ValidationException::withMessages(['amount' => 'مبلغ الاسترجاع أكبر من اللي اتدفع للطلب ده.']);
            }

            $payment = Payment::create([
                'order_id' => $order->id,
                'amount' => (int) $d['amount'],
                'kind' => $d['kind'],
                'method' => $d['method'],
                'paid_at' => ! empty($d['paid_at']) ? $d['paid_at'] : now()->toDateString(),
                'note' => $d['note'] ?? null,
                'user_id' => $by->id,
            ]);

            // Refunds never move the status; zero-deposit orders (price still pending) never auto-advance.
            if ($d['kind'] !== 'refund') {
                $fresh = Order::withMoney()->findOrFail($order->id);
                if ($fresh->status === OrderStatus::New
                    && (int) $fresh->deposit_due > 0
                    && (int) $fresh->paid >= (int) $fresh->deposit_due) {
                    $this->status->change($fresh, OrderStatus::DepositPaid, null, 'اتدفع العربون');
                    $order->status = OrderStatus::DepositPaid;
                    $order->syncOriginalAttribute('status');
                }
            }

            return $payment;
        });
    }
}
