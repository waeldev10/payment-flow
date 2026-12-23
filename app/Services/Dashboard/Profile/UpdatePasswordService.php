<?php

namespace App\Services\Dashboard\Profile;

use App\Models\User;

class UpdatePasswordService
{
    public function handle(User $user, string $password): void
    {
        $user->update([
            'password' => $password,
        ]);
    }
}
