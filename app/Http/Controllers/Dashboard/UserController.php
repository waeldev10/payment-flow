<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('dashboard.users.index');
    }

    public function create(): View
    {
        return view('dashboard.users.create');
    }

    public function edit(User $user): View
    {
        Gate::forUser(auth('admin')->user())->authorize('update', $user);

        return view('dashboard.users.edit', [
            'user' => $user,
        ]);
    }
}
