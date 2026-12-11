<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlaceOrderRequest;
use App\Models\Order;
use App\Services\OrderPlacer;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function store(PlaceOrderRequest $request, OrderPlacer $placer): JsonResponse
    {
        $data = $request->validated();
        $hasCustom = collect($data['items'])->contains(fn ($i) => $i['kind'] === 'custom');

        $order = $placer->place($data, $hasCustom ? OrderSource::SiteCustom : OrderSource::Site);
        $created = $order->wasRecentlyCreated;
        $order = Order::withMoney()->findOrFail($order->id);

        return response()->json([
            'code' => $order->code,
            'items_total' => (int) $order->items_total,
            'deposit_due' => (int) $order->deposit_due,
            'price_pending' => (bool) $order->price_pending,
            'due_date' => $order->due_date->toDateString(),
            'rush' => (bool) $order->rush,
        ], $created ? 201 : 200);
    }
}
