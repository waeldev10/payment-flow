<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrderService
{
    public function handle(User $customer, string $productId, int $quantity, string $submissionKey): Order
    {
        $cacheKey = 'order-submission:'.$customer->getKey().':'.$submissionKey;

        return Cache::lock($cacheKey.':lock', 10)->block(5, function () use ($cacheKey, $customer, $productId, $quantity): Order {
            $existingOrderId = Cache::get($cacheKey);

            if (is_string($existingOrderId)) {
                return Order::query()->whereBelongsTo($customer)->findOrFail($existingOrderId);
            }

            $order = DB::transaction(function () use ($customer, $productId, $quantity): Order {
                $product = Product::query()->whereKey($productId)->where('is_active', true)->lockForUpdate()->first();

                if ($product === null) {
                    throw ValidationException::withMessages(['product' => __('orders.product_unavailable')]);
                }

                if ($quantity < 1 || $quantity > 100) {
                    throw ValidationException::withMessages(['quantity' => __('orders.quantity_range')]);
                }

                if ($product->price > intdiv(PHP_INT_MAX, $quantity)) {
                    throw ValidationException::withMessages(['quantity' => __('orders.total_too_large')]);
                }

                $total = $product->price * $quantity;
                $order = Order::query()->create([
                    'user_id' => $customer->getKey(),
                    'order_number' => 'ORD-'.Str::upper((string) Str::ulid()),
                    'status' => OrderStatus::Pending,
                    'subtotal' => $total,
                    'discount_amount' => 0,
                    'total_amount' => $total,
                    'currency' => $product->currency,
                    'customer_email' => $customer->email,
                ]);

                $order->items()->create([
                    'product_id' => $product->getKey(),
                    'product_name' => $product->name,
                    'unit_price' => $product->price,
                    'quantity' => $quantity,
                    'total_price' => $total,
                ]);

                return $order;
            });

            Cache::put($cacheKey, $order->getKey(), now()->addHour());

            return $order;
        });
    }
}
