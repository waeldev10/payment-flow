<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function view(User $user, Order $order): bool
    {
        return $user->role->isAdmin() || $this->owns($user, $order);
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->role->isAdmin() || $this->owns($user, $order);
    }

    public function delete(User $user, Order $order): bool
    {
        return ($user->role->isAdmin() || $this->owns($user, $order))
            && $order->status === OrderStatus::Cancelled;
    }

    public function restore(User $user, Order $order): bool
    {
        return $user->role->isAdmin()
            && $order->trashed();
    }

    public function forceDelete(User $user, Order $order): bool
    {
        return $user->role->isAdmin()
            && $order->trashed()
            && $order->status === OrderStatus::Cancelled;
    }

    private function owns(User $user, Order $order): bool
    {
        return (string) $order->user_id === (string) $user->getKey();
    }
}
