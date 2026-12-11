<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;

class BadgeController extends Controller
{
    public function __invoke()
    {
        return response()->json(['new' => Order::query()->where('status', OrderStatus::New->value)->count()])
            ->header('Cache-Control', 'no-store');
    }
}
