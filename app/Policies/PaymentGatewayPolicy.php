<?php

namespace App\Policies;

use App\Models\PaymentGateway;
use App\Models\User;

class PaymentGatewayPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function update(User $user, PaymentGateway $gateway): bool
    {
        return $user->role->isAdmin() && ! $gateway->trashed();
    }
}
