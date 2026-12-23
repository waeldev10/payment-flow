<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('admin.login'));
        }

        if (! $user->role->isAdmin()) {
            abort(403, __('auth.admin_only'));
        }

        $storefrontUser = Auth::guard('web')->user();

        if ($storefrontUser instanceof User && ! $storefrontUser->is($user)) {
            Auth::guard('admin')->logout();

            return redirect()->guest(route('admin.login'));
        }

        return $next($request);
    }
}
