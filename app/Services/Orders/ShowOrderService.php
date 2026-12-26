<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ShowOrderService
{
    public function __construct(
        private readonly CancelOrderService $cancelOrderService,
        private readonly DeleteOrderService $deleteOrderService,
    ) {}

    /**
     * @return array{order: Order, canCancel: bool, canDelete: bool}
     */
    public function forCustomer(string $orderId, User $customer): array
    {
        $order = $customer->orders()
            ->with([
                'items' => fn ($items) => $items->orderBy('created_at')->orderBy('id'),
                'items.product:id,image,deleted_at',
                'payments' => fn ($payments) => $payments->latest(),
                'payments.attempts' => fn ($attempts) => $attempts->select(['id', 'payment_id', 'attempt_number', 'status', 'gateway_reference', 'checkout_url', 'initiated_at', 'completed_at'])->orderByDesc('attempt_number'),
            ])
            ->whereKey($orderId)
            ->firstOrFail();

        Gate::forUser($customer)->authorize('view', $order);

        return $this->details($order);
    }

    /**
     * @return array{order: Order, canCancel: bool, canDelete: bool}
     */
    public function forAdmin(string $orderId, User $admin): array
    {
        $order = Order::query()
            ->with([
                'user:id,name,email,deleted_at',
                'items' => fn ($items) => $items->orderBy('created_at')->orderBy('id'),
                'items.product:id,image,deleted_at',
                'payments' => fn ($payments) => $payments->latest(),
                'payments.attempts' => fn ($attempts) => $attempts->select(['id', 'payment_id', 'attempt_number', 'status', 'gateway_id', 'completed_at']),
                'payments.refunds',
            ])
            ->whereKey($orderId)
            ->firstOrFail();

        Gate::forUser($admin)->authorize('view', $order);

        return $this->details($order);
    }

    /**
     * @return array{order: Order, canCancel: bool, canDelete: bool}
     */
    private function details(Order $order): array
    {
        return [
            'order' => $order,
            'canCancel' => $this->cancelOrderService->canCancel($order),
            'canDelete' => $this->deleteOrderService->canDelete($order),
        ];
    }
}
