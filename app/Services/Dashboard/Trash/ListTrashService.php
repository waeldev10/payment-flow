<?php

namespace App\Services\Dashboard\Trash;

use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ListTrashService
{
    /**
     * @param  'users'|'products'|'orders'|'gateways'  $type
     * @return array{
     *     items: LengthAwarePaginator<int, User|Product|Order|PaymentGateway>,
     *     counts: array{users: int, products: int, orders: int, gateways: int}
     * }
     */
    public function handle(
        string $type,
        string $search,
        ?string $dateFrom,
        ?string $dateTo,
        User $admin,
        int $perPage = 10,
    ): array {
        $query = match ($type) {
            'users' => User::onlyTrashed()
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                }),
            'products' => Product::onlyTrashed()
                ->where('created_by', $admin->getKey())
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('slug', 'like', "%{$search}%");
                    });
                }),
            'orders' => Order::onlyTrashed()
                ->with('user')
                ->withCount(['payments' => fn (Builder $query) => $query->withTrashed()])
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $query) use ($search): void {
                        $query->where('order_number', 'like', "%{$search}%")
                            ->orWhere('customer_email', 'like', "%{$search}%")
                            ->orWhereHas('user', fn (Builder $query) => $query->withTrashed()->where('name', 'like', "%{$search}%"));
                    });
                }),
            'gateways' => PaymentGateway::onlyTrashed()
                ->withCount([
                    'attempts' => fn (Builder $query) => $query->withTrashed(),
                    'webhookEvents' => fn (Builder $query) => $query->withTrashed(),
                ])
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
                }),
        };

        $items = $query
            ->when($dateFrom !== null, fn (Builder $query) => $query->whereDate('deleted_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $query) => $query->whereDate('deleted_at', '<=', $dateTo))
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return [
            'items' => $items,
            'counts' => $this->counts($admin),
        ];
    }

    /**
     * @return array{users: int, products: int, orders: int, gateways: int}
     */
    public function counts(User $admin): array
    {
        return [
            'users' => User::onlyTrashed()->count(),
            'products' => Product::onlyTrashed()->where('created_by', $admin->getKey())->count(),
            'orders' => Order::onlyTrashed()->count(),
            'gateways' => PaymentGateway::onlyTrashed()->count(),
        ];
    }
}
