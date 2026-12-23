<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function view(User $user, User $target): bool
    {
        return $user->role->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->role->isAdmin();
    }

    public function delete(User $user, User $target): bool
    {
        return $user->role->isAdmin() && ! $user->is($target);
    }

    public function restore(User $user, User $target): bool
    {
        return $user->role->isAdmin();
    }

    public function forceDelete(User $user, User $target): bool
    {
        return $user->role->isAdmin() && ! $user->is($target);
    }

    public function updateProfile(User $user, User $target): bool
    {
        return $user->is($target);
    }
}
