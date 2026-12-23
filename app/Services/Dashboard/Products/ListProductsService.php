<?php

namespace App\Services\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListProductsService
{
    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function handle(
        string $search,
        ?bool $isActive,
        string $sort,
        bool $trashed = false,
        int $perPage = 12,
        string $pageName = 'page',
        ?User $owner = null,
    ): LengthAwarePaginator
    {
        $query = Product::query()
            ->when($owner !== null, fn ($query) => $query->where('created_by', $owner->getKey()))
            ->when($trashed, fn ($query) => $query->onlyTrashed())
            ->when($isActive !== null, fn ($query) => $query->where('is_active', $isActive))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            });

        match ($sort) {
            'price_asc' => $query->orderBy('price')->orderByDesc('created_at')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('price')->orderByDesc('created_at')->orderByDesc('id'),
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query->paginate($perPage, pageName: $pageName);
    }
}
