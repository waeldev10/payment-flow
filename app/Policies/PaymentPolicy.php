<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->role->isAdmin();
    }

    public function viewForCustomer(User $user, Payment $payment): bool
    {
        if ($user->role->isAdmin()) {
            return true;
        }

        return $payment->order !== null
            && (string) $payment->order->user_id === (string) $user->getKey();
    }
}
