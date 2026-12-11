<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Support\OrderFilters;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /** Customers are not a table: they are orders grouped by phone. */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $groups = Order::query()
            ->selectRaw('phone, COUNT(*) as orders_count, MAX(id) as last_id')
            ->when($q !== '', function ($query) use ($q) {
                $match = Order::query()->select('phone');
                OrderFilters::search($match, $q);
                $query->whereIn('phone', $match);
            })
            ->groupBy('phone')
            ->orderByDesc('last_id')
            ->paginate(30)->withQueryString();

        $phones = $groups->getCollection()->pluck('phone')->all();
        $latest = Order::query()->whereIn('id', $groups->getCollection()->pluck('last_id'))->get()->keyBy('phone');
        $paid = Payment::query()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->whereIn('orders.phone', $phones)
            ->selectRaw("orders.phone as phone, SUM(CASE WHEN payments.kind = 'refund' THEN -payments.amount ELSE payments.amount END) as paid")
            ->groupBy('orders.phone')->pluck('paid', 'phone');

        $groups->getCollection()->transform(fn ($g) => (object) [
            'phone' => $g->phone,
            'name' => $latest[$g->phone]->customer_name ?? $g->phone,
            'orders_count' => (int) $g->orders_count,
            'paid' => (int) ($paid[$g->phone] ?? 0),
            'last_at' => $latest[$g->phone]->created_at ?? null,
        ]);

        return view('admin.customers.index', ['tab' => 'more', 'customers' => $groups, 'q' => $q]);
    }

    public function show(string $phone)
    {
        $orders = Order::query()->withMoney()->where('orders.phone', $phone)
            ->orderByDesc('orders.id')->get();
        abort_if($orders->isEmpty(), 404);

        return view('admin.customers.show', [
            'tab' => 'more',
            'phone' => $phone,
            'name' => $orders->first()->customer_name,
            'orders' => $orders,
            'paid' => (int) $orders->sum('paid'),
        ]);
    }
}
