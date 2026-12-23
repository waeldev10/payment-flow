<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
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
        return view('dashboard.users.edit', [
            'user' => $user,
        ]);
    }
}
