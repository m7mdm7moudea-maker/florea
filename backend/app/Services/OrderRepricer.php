<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderRepricer
{
    /** Call after any change to an order's items or discount/shipping. */
    public function sync(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $fresh = Order::withMoney()->lockForUpdate()->findOrFail($order->id);
            $pending = $fresh->items()->whereNull('unit_price')->exists();
            $itemsTotal = (int) $fresh->items_total;

            if (! $pending && (int) $fresh->discount > $itemsTotal + (int) $fresh->shipping_fee) {
                throw ValidationException::withMessages(['discount' => 'الخصم أكبر من إجمالي الطلب.']);
            }

            $update = ['price_pending' => $pending];
            // Only the "unknown price" -> "known price" flip fills the deposit; an edited deposit is never overwritten.
            if ($fresh->price_pending && ! $pending && (int) $fresh->deposit_due === 0) {
                $update['deposit_due'] = Money::deposit($itemsTotal, (int) Setting::current()->deposit_percent);
            }
            $fresh->update($update);
            $order->setRawAttributes(array_merge($order->getAttributes(), $update), false);
        });
    }
}
