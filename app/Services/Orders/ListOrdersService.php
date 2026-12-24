<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListOrdersService
{
    /**
     * @return LengthAwarePaginator<int, Order>
     */
    public function handle(
        string $search,
        string $status,
        ?string $dateFrom,
        ?string $dateTo,
        int $perPage = 10,
        ?User $customer = null,
        bool $trashed = false,
    ): LengthAwarePaginator {
        return Order::query()
            ->when($trashed, fn ($query) => $query->onlyTrashed())
            ->when($customer !== null, fn ($query) => $query->where('user_id', $customer->getKey()))
            ->with($customer !== null
                ? [
                    'items' => fn ($items) => $items->orderBy('created_at')->orderBy('id'),
                    'items.product:id,image,deleted_at',
                ]
                : ['user:id,name,email,deleted_at'])
            ->when($customer === null && $trashed, function ($query): void {
                $query->withCount([
                    'payments as all_payments_count' => fn ($payments) => $payments->withTrashed(),
                ]);
            })
            ->when($search !== '', function ($query) use ($search, $customer): void {
                $query->where(function ($query) use ($search, $customer): void {
                    $query->where('order_number', 'like', "%{$search}%")
                        ->orWhere('customer_email', 'like', "%{$search}%");

                    if ($customer !== null) {
                        $query->orWhereHas('items', fn ($items) => $items->where('product_name', 'like', "%{$search}%"));

                        return;
                    }

                    $query->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($dateFrom !== null, fn ($query) => $query->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->whereDate('created_at', '<=', $dateTo))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
