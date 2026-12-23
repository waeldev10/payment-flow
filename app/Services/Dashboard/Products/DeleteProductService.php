<?php

namespace App\Services\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeleteProductService
{
    public function handle(Product $product, User $owner): void
    {
        if (! $owner->role->isAdmin()) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($product, $owner): void {
            $target = Product::query()
                ->where('created_by', $owner->getKey())
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $target->delete()) {
                throw new RuntimeException('Unable to soft delete the product.');
            }
        });
    }
}
