<?php

namespace App\Services\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class SaveProductService
{
    /**
     * @param  array{name: string, description: ?string, price: string, currency: string, is_active: bool}  $data
     */
    public function handle(array $data, User $creator, ?Product $product = null, ?UploadedFile $image = null): Product
    {
        if (! $creator->role->isAdmin()) {
            throw new AuthorizationException;
        }

        if ($product?->exists && ($product->created_by === null || (string) $product->created_by !== (string) $creator->getKey())) {
            throw (new ModelNotFoundException)->setModel(Product::class, [$product->getKey()]);
        }

        $product ??= new Product;
        $slug = $this->suggestSlug($data['name'], $product);

        $attributes = [
            'created_by' => $product->exists ? $product->created_by : $creator->getKey(),
            'name' => trim($data['name']),
            'slug' => $slug,
            'description' => $data['description'],
            'price' => $this->toMinorUnits($data['price']),
            'currency' => $data['currency'],
            'is_active' => $data['is_active'],
        ];

        $oldImage = null;
        $storedImage = null;

        if ($image !== null) {
            $oldImage = $product->image;
            $storedImage = $image->storePublicly('products', 'public');

            if (! is_string($storedImage)) {
                throw new RuntimeException('Unable to store the product image.');
            }

            $attributes['image'] = $storedImage;
        }

        try {
            if (! $product->fill($attributes)->save()) {
                throw new RuntimeException('Unable to save the product.');
            }
        } catch (\Throwable $exception) {
            if (is_string($storedImage)) {
                Storage::disk('public')->delete($storedImage);
            }

            throw $exception;
        }

        if ($image !== null && filled($oldImage)) {
            $this->deleteImageWhenUnreferenced($oldImage, $product);
        }

        return $product;
    }

    public function suggestSlug(string $name, ?Product $product = null): string
    {
        $baseSlug = Str::slug($name) ?: 'product';
        $slug = $baseSlug;
        $suffix = 1;

        while (Product::withTrashed()
            ->where('slug', $slug)
            ->when($product?->exists, fn ($query) => $query->whereKeyNot($product->getKey()))
            ->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }

    private function deleteImageWhenUnreferenced(string $image, Product $product): void
    {
        if (! str_starts_with($image, 'products/') || str_contains($image, '..')) {
            return;
        }

        if (Product::withTrashed()->where('image', $image)->whereKeyNot($product->getKey())->exists()) {
            return;
        }

        Storage::disk('public')->delete($image);
    }

    private function toMinorUnits(string $price): int
    {
        [$major, $fraction] = array_pad(explode('.', $price, 2), 2, '');

        return ((int) $major * 100) + (int) str_pad($fraction, 2, '0');
    }
}
