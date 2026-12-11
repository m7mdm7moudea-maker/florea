<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderStatusChanger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderStatusController extends Controller
{
    use Responds;

    public function store(Request $request, Order $order, OrderStatusChanger $changer)
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_column(OrderStatus::cases(), 'value'))],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['status.in' => 'الحالة دي مش معروفة.']);

        $to = OrderStatus::from($data['status']);
        $same = $order->status === $to;
        $changer->change($order, $to, $request->user(), $data['note'] ?? null);

        return $this->done($request, $same ? 'الطلب أصلًا «'.$to->label().'»' : 'الطلب بقى «'.$to->label().'»', url('/admin/orders/'.$order->id));
    }
}
