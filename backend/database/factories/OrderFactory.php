<?php

namespace Database\Factories;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'source' => OrderSource::Site,
            'status' => OrderStatus::New,
            'customer_name' => 'عميلة تجريبية',
            'phone' => '01'.fake()->numerify('#########'),
            'governorate' => 'القاهرة',
            'address' => null,
            'wanted_date' => null,
            'due_date' => now()->addDays(4)->toDateString(),
            'rush' => false,
            'shipping_fee' => 0,
            'discount' => 0,
            'deposit_due' => 0,
            'price_pending' => false,
            'notes' => null,
        ];
    }
}
