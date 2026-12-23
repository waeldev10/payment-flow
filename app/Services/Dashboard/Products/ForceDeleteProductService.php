<?php

namespace App\Services\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ForceDeleteProductService
{
    public function handle(Product $product, User $owner): bool
    {
        if (! $owner->role->isAdmin()) {
            throw new AuthorizationException;
        }

        $image = DB::transaction(function () use ($product, $owner): ?string {
            $target = Product::onlyTrashed()
                ->where('created_by', $owner->getKey())
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $image = $target->image;
            if (! $target->forceDelete()) {
                throw new RuntimeException('Unable to permanently delete the product.');
            }

            return $image;
        });

        if (! filled($image)) {
            return true;
        }

        if (! str_starts_with($image, 'products/') || str_contains($image, '..')) {
            return true;
        }

        try {
            $disk = Storage::disk('public');

            if (Product::withTrashed()->where('image', $image)->exists()) {
                return true;
            }

            return ! $disk->exists($image) || $disk->delete($image);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
