<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\OrderFilters;
use App\Support\Phone;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $f = [
            'q' => trim((string) $request->query('q', '')),
            'status' => OrderStatus::tryFrom((string) $request->query('status', ''))?->value ?? '',
            'source' => OrderSource::tryFrom((string) $request->query('source', ''))?->value ?? '',
            'sort' => $request->query('sort') === 'new' ? 'new' : 'due',
            'due' => $request->query('due') === 'week' ? 'week' : '',
            'created' => in_array($request->query('created'), ['today', 'month'], true) ? $request->query('created') : '',
        ];

        $query = Order::query()->withMoney();
        OrderFilters::apply($query, $f);
        $f['sort'] === 'new'
            ? $query->orderByDesc('orders.created_at')->orderByDesc('orders.id')
            : $query->orderBy('orders.due_date')->orderBy('orders.id');

        $orders = $query->paginate(30)->withQueryString();

        return view('admin.orders.index', [
            'tab' => 'orders',
            'orders' => $orders,
            'f' => $f,
            'hasAny' => Order::query()->exists(),
        ]);
    }

    public function show(Order $order)
    {
        $order = Order::query()->withMoney()->with(['items', 'payments' => fn ($q) => $q->orderBy('paid_at')->orderBy('id'), 'events.user'])->findOrFail($order->id);
        $first = trim(explode(' ', trim($order->customer_name))[0] ?? '');
        $wa = null;
        if (preg_match('/^01[0125]\d{8}$/', $order->phone)) {
            $text = 'أهلاً '.$first.'، بخصوص طلبك '.$order->code.' من فلوريا: حالته دلوقتي «'.$order->status->label().'».';
            $wa = 'https://wa.me/'.Phone::whatsapp($order->phone).'?text='.rawurlencode($text);
        }

        return view('admin.orders.show', [
            'tab' => 'orders',
            'order' => $order,
            'wa' => $wa,
            'events' => $order->events->sortByDesc(fn ($e) => $e->at->timestamp * 1000000 + $e->id)->values(),
        ]);
    }
}
