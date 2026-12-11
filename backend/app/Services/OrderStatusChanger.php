<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderStatusChanger
{
    /** Any status may be set (including going back); every real change is logged. */
    public function change(Order $order, OrderStatus $to, ?User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($order, $to, $by, $note) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status === $to) {
                return;
            }
            $locked->update(['status' => $to]);
            OrderEvent::create([
                'order_id' => $locked->id, 'status' => $to->value,
                'at' => now(), 'note' => $note, 'user_id' => $by?->id,
            ]);
            $order->status = $to;
            $order->syncOriginalAttribute('status');
        });
    }
}
