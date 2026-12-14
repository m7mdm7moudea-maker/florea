<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreOrderRequest;
use App\Http\Requests\Admin\UpdateOrderRequest;
use App\Models\MailLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Services\OrderPlacer;
use App\Services\OrderRepricer;
use App\Support\Fmt;
use App\Support\OrderFilters;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    use Responds;

    public function index(Request $request)
    {
        $f = [
            'q' => trim((string) $request->query('q', '')),
            'status' => OrderStatus::tryFrom((string) $request->query('status', ''))?->value ?? '',
            'source' => OrderSource::tryFrom((string) $request->query('source', ''))?->value ?? '',
            'sort' => $request->query('sort') === 'new' ? 'new' : 'due',
            'due' => in_array($request->query('due'), array_keys(OrderFilters::DUE), true) ? $request->query('due') : '',
            'price' => $request->query('price') === 'pending' ? 'pending' : '',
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
            'mails' => MailLog::query()->where('order_id', $order->id)->where('key', '!=', 'admin_new_order')->orderBy('id')->get(),
            'events' => $order->events->sortByDesc(fn ($e) => $e->at->timestamp * 1000000 + $e->id)->values(),
        ]);
    }

    public function create()
    {
        $settings = Setting::current();

        return view('admin.orders.create', [
            'tab' => 'orders',
            'products' => Product::query()->orderBy('sort')->orderBy('id')->get(['id', 'name_ar', 'price', 'discount_percent']),
            'governorates' => $settings->governorates ?? [],
            'depositPercent' => (int) $settings->deposit_percent,
        ]);
    }

    public function store(StoreOrderRequest $request, OrderPlacer $placer)
    {
        $data = $request->validated();
        $source = OrderSource::from($data['source']);
        $due = $data['due_date'] ?? null;

        $order = DB::transaction(function () use ($placer, $data, $source, $request, $due) {
            $order = $placer->place([
                'customer' => $data['customer'],
                'items' => $data['items'],
                'shipping_fee' => (int) ($data['shipping_fee'] ?? 0),
                'discount' => (int) ($data['discount'] ?? 0),
            ], $source, $request->user());
            if ($due !== null) {
                // An explicit due date overrides the computed one (rush stays as computed).
                $order->update(['due_date' => $due]);
            }

            return $order;
        });

        return $this->done($request, 'اتسجّل الطلب '.$order->code, url('/admin/orders/'.$order->id));
    }

    public function update(UpdateOrderRequest $request, Order $order, OrderRepricer $repricer)
    {
        $data = $request->validated();
        if (isset($data['phone'])) {
            $data['phone'] = Phone::normalize($data['phone']);
        }
        if (array_key_exists('rush', $data)) {
            $data['rush'] = (bool) $data['rush'];
        }

        DB::transaction(function () use ($order, $data, $repricer) {
            $order->update($data);
            $repricer->sync($order); // rolls the update back if the discount now exceeds the total
        });

        return $this->done($request, 'اتحفظ الطلب', url('/admin/orders/'.$order->id));
    }

    public function updateItem(Request $request, Order $order, OrderItem $item, OrderRepricer $repricer)
    {
        abort_unless($item->order_id === $order->id, 404);
        $request->merge(array_map(Fmt::latin(...), $request->only(['unit_price', 'unit_cost', 'qty'])));
        $data = $request->validate([
            'unit_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'unit_cost' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'qty' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],
        ], ['*.integer' => 'اكتب رقم صحيح (من غير كسور).', '*.min' => 'الرقم مايكونش بالسالب.', 'qty.max' => 'الكمية لحد ٢٠ بس.']);

        DB::transaction(function () use ($item, $order, $data, $repricer) {
            $old = (int) Order::query()->withMoney()->findOrFail($order->id)->items_total;
            $item->update($data);
            $repricer->sync($order, $old);
        });

        return $this->done($request, 'اتحفظ البند', url('/admin/orders/'.$order->id));
    }
}
