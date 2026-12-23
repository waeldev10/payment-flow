<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;

class AuthenticateUserService
{
    /**
     * Validate the given credentials without authenticating the user.
     */
    public function validateCredentials(string $guard, string $email, string $password): ?User
    {
        $auth = Auth::guard($guard);

        if (! $auth instanceof SessionGuard) {
            return null;
        }

        if (! $auth->validate(['email' => $email, 'password' => $password])) {
            return null;
        }

        $user = $auth->getLastAttempted();

        return $user instanceof User ? $user : null;
    }

    /**
     * Log the given user into the application.
     */
    public function login(string $guard, User $user, bool $remember = false): void
    {
        Auth::guard($guard)->login($user, $remember);
    }
}
