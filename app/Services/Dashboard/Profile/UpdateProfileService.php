<?php

namespace App\Services\Dashboard\Profile;

use App\Models\User;

class UpdateProfileService
{
    public function handle(User $user, string $name, string $email): User
    {
        $user->update([
            'name' => $name,
            'email' => $email,
        ]);

        return $user;
    }
}
