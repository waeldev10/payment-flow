<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\DashboardIdentitySynchronizer;
use App\Services\Auth\DashboardReturnLocation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function __construct(
        private readonly DashboardIdentitySynchronizer $synchronizer,
        private readonly DashboardReturnLocation $returnLocation,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->synchronizer->synchronize() ?? Auth::guard('admin')->user();

        if (! $user instanceof User) {
            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->guest(route('admin.login'));
        }

        if (! $user->role->isAdmin()) {
            abort(403, __('auth.admin_only'));
        }

        $response = $next($request);

        if ($response->isSuccessful()) {
            $this->returnLocation->remember($request, $user);
        }

        return $response;
    }
}
