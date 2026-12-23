<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LogoutUserService;
use Illuminate\Http\RedirectResponse;

class CustomerLogoutController extends Controller
{
    public function destroy(LogoutUserService $logout): RedirectResponse
    {
        $logout->handle('web');

        return redirect()->route('home')->with('toast', [
            'type' => 'success',
            'title' => 'تم تسجيل الخروج',
            'message' => 'تم تسجيل الخروج بنجاح.',
        ]);
    }
}
