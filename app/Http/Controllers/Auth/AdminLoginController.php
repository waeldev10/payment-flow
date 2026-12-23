<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LogoutUserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AdminLoginController extends Controller
{
    public function create(): View
    {
        return view('admin.auth.login');
    }

    public function destroy(LogoutUserService $logout): RedirectResponse
    {
        $logout->handle('admin');

        session()->put('dashboard_logout_marker', true);

        return redirect()->route('admin.login')->with('toast', [
            'type' => 'success',
            'title' => 'تم تسجيل الخروج',
            'message' => 'تم تسجيل الخروج من لوحة التحكم.',
        ]);
    }
}
