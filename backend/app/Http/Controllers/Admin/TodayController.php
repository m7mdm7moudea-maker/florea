<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Attention;
use App\Support\OrderFilters;

class TodayController extends Controller
{
    public function __invoke()
    {
        $count = function (callable $scope): int {
            $q = Order::query();
            $scope($q);

            return $q->count();
        };

        // The same scopes the orders list uses for the links behind each card.
        $monthly = Order::query()->withMoney();
        OrderFilters::monthSales($monthly);

        $cards = [
            'new_today' => $count(OrderFilters::createdToday(...)),
            'due_week' => $count(OrderFilters::dueThisWeek(...)),
            'ready' => Order::query()->where('status', OrderStatus::Ready->value)->count(),
            'month_sales' => $monthly->get()->sum(fn (Order $o) => $o->total()),
        ];

        $upcoming = Order::query()->withMoney()
            ->whereNotIn('orders.status', OrderFilters::CLOSED)
            ->orderBy('orders.due_date')->orderBy('orders.id')
            ->limit(20)->get();

        return view('admin.today', ['tab' => 'today', 'cards' => $cards, 'upcoming' => $upcoming, 'hasAny' => Order::query()->exists(), 'attention' => Attention::now()]);
    }
}
