<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        $amount = fake()->numberBetween(100, 100000);

        return [
            'user_id' => User::factory(),
            'order_number' => 'ORD-'.Str::upper((string) Str::ulid()),
            'status' => OrderStatus::Pending,
            'subtotal' => $amount,
            'discount_amount' => 0,
            'total_amount' => $amount,
            'currency' => config('payment.default_currency'),
            'customer_email' => fake()->safeEmail(),
        ];
    }
}
