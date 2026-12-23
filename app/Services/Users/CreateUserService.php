<?php

namespace App\Services\Users;

use App\Enums\UserRole;
use App\Models\User;

class CreateUserService
{
    public function handle(string $name, string $email, string $password, UserRole $role): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => $role,
        ]);
    }
}
