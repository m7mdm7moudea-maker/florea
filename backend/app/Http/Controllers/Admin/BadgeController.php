<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Attention;

class BadgeController extends Controller
{
    public function __invoke()
    {
        // `new` is on «الطلبات», `urgent` (the red lines of «محتاج منك») on «النهارده»
        return response()->json(['new' => Order::query()->where('status', OrderStatus::New->value)->count(), 'urgent' => Attention::urgent()])
            ->header('Cache-Control', 'no-store');
    }
}
