<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LogoutUserService;
use Illuminate\Http\RedirectResponse;

class AdminLoginController extends Controller
{
    public function destroy(LogoutUserService $logout): RedirectResponse
    {
        $logout->handle('admin');

        return redirect()->route('admin.login')->with('toast', [
            'type' => 'success',
            'title' => 'تم تسجيل الخروج',
            'message' => 'تم تسجيل الخروج بنجاح.',
        ]);
    }
}
