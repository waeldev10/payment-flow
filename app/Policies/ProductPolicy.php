<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function view(User $user, Product $product): bool
    {
        return $this->owns($user, $product);
    }

    public function create(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function update(User $user, Product $product): bool
    {
        return $this->owns($user, $product) && ! $product->trashed();
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->owns($user, $product) && ! $product->trashed();
    }

    public function restore(User $user, Product $product): bool
    {
        return $this->owns($user, $product) && $product->trashed();
    }

    public function forceDelete(User $user, Product $product): bool
    {
        return $this->owns($user, $product) && $product->trashed();
    }

    private function owns(User $user, Product $product): bool
    {
        return $user->role->isAdmin()
            && $product->created_by !== null
            && (string) $product->created_by === (string) $user->getKey();
    }
}
