<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $guards = $guards === [] ? [null] : $guards;

        foreach ($guards as $guard) {
            $guardName = $guard ?? Auth::getDefaultDriver();
            $user = Auth::guard($guardName)->user();

            if (! $user instanceof User) {
                continue;
            }

            if ($guardName === 'admin') {
                $storefrontUser = Auth::guard('web')->user();

                if ($storefrontUser instanceof User && ! $storefrontUser->is($user)) {
                    Auth::guard('admin')->logout();

                    continue;
                }
            }

            return redirect()->route($guardName === 'admin' ? 'dashboard.index' : 'profile.show');
        }

        return $next($request);
    }
}
