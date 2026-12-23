<?php

namespace App\Services\Dashboard\Users;

use App\Models\User;

class RestoreUserService
{
    public function handle(User $user): void
    {
        if ($user->trashed()) {
            $user->restore();
        }
    }
}
