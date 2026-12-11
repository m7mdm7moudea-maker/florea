<?php

namespace App\Services;

use App\Models\Order;
use App\Support\Phone;

class OrderTracker
{
    /** Public order summary for code + phone. Never includes phone, address, full name, notes or unit prices. */
    public function find(string $code, string $phone): ?array
    {
        $normalized = Phone::normalize($phone);
        $code = strtoupper(trim($code));
        if ($normalized === null || $code === '') {
            return null;
        }

        $order = Order::withMoney()
            ->where('code', $code)->where('phone', $normalized)
            ->with(['items.product' => fn ($q) => $q->withTrashed(), 'items', 'events' => fn ($q) => $q->orderBy('at')->orderBy('id')])
            ->first();
        if ($order === null) {
            return null;
        }

        $parts = preg_split('/\s+/u', trim($order->customer_name)) ?: [];

        return [
            'code' => $order->code,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'first_name' => $parts[0] ?? '',
            'due_date' => $order->due_date->toDateString(),
            'price_pending' => (bool) $order->price_pending,
            'balance' => $order->price_pending ? null : $order->balance(),
            'items' => $order->items->map(fn ($i) => [
                'name' => $i->product?->name_ar ?? $i->name_snapshot,
                'name_en' => $i->product?->name_en ?? $i->name_snapshot,
                'qty' => (int) $i->qty,
            ])->values()->all(),
            'events' => $order->events->map(fn ($e) => [
                'status' => $e->status->value,
                'label' => $e->status->label(),
                'at' => $e->at->timezone(config('app.timezone'))->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
