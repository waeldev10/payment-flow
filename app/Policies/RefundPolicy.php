<?php

namespace App\Policies;

use App\Models\Refund;
use App\Models\User;

class RefundPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function view(User $user, Refund $refund): bool
    {
        return $user->role->isAdmin();
    }

    public function verify(User $user, Refund $refund): bool
    {
        return $user->role->isAdmin() && ! $refund->trashed();
    }

    public function delete(User $user, Refund $refund): bool
    {
        return $user->role->isAdmin() && ! $refund->trashed();
    }

    public function restore(User $user, Refund $refund): bool
    {
        return $user->role->isAdmin() && $refund->trashed();
    }

    public function forceDelete(User $user, Refund $refund): bool
    {
        return $user->role->isAdmin() && $refund->trashed();
    }
}
