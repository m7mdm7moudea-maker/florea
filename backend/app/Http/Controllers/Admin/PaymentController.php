<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\PaymentRecorder;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    use Responds;

    public function store(Request $request, Order $order, PaymentRecorder $payments)
    {
        // PaymentRecorder validates (amount >= 1, kind, method) and throws a ValidationException.
        $payments->record($order, $request->only(['amount', 'kind', 'method', 'paid_at', 'note']), $request->user());

        return $this->done($request, 'اتسجّلت الدفعة', url('/admin/orders/'.$order->id));
    }
}
