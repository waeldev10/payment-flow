<?php

namespace App\Services\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutUserService
{
    public function __construct(private readonly Request $request) {}

    public function handle(string $guard): void
    {
        Auth::guard($guard)->logout();

        $this->request->session()->regenerate(true);
    }
}
