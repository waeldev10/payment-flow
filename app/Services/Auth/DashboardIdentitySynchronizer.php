<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class DashboardIdentitySynchronizer
{
    public function storefrontAdmin(): ?User
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User || ! $user->role->isAdmin()) {
            return null;
        }

        return $user;
    }

    public function synchronize(): ?User
    {
        if (session()->has('dashboard_logout_marker')) {
            return null;
        }

        $storefrontAdmin = $this->storefrontAdmin();

        if ($storefrontAdmin === null) {
            return null;
        }

        $dashboardUser = Auth::guard('admin')->user();

        if ($dashboardUser instanceof User && $dashboardUser->is($storefrontAdmin)) {
            return $storefrontAdmin;
        }

        if ($dashboardUser instanceof User) {
            Auth::guard('admin')->logout();
        }

        Auth::guard('admin')->login($storefrontAdmin);

        return $storefrontAdmin;
    }
}
