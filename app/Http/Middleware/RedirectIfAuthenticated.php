<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\DashboardIdentitySynchronizer;
use App\Services\Auth\DashboardReturnLocation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $guards = $guards === [] ? [null] : $guards;

        foreach ($guards as $guard) {
            $guardName = $guard ?? Auth::getDefaultDriver();

            if ($guardName === 'admin') {
                app(DashboardIdentitySynchronizer::class)->synchronize();
            }

            $user = Auth::guard($guardName)->user();

            if (! $user instanceof User) {
                continue;
            }

            $intended = $request->session()->pull('url.intended');
            $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;
            $isDashboardPath = is_string($path) && str_starts_with($path, '/dashboard');
            $isStorefrontPath = is_string($path)
                && ! str_starts_with($path, '/dashboard')
                && ! str_starts_with($path, '/admin');
            $destination = $guardName === 'admin'
                ? app(DashboardReturnLocation::class)->destination($request, $user, $isDashboardPath ? $intended : null)
                : ($isStorefrontPath ? $intended : route('profile.show'));

            return redirect()->to($destination);
        }

        return $next($request);
    }
}
