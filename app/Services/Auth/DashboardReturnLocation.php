<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class DashboardReturnLocation
{
    private const SESSION_KEY = 'admin.dashboard_return_location';

    public function remember(Request $request, User $admin): void
    {
        if (! $request->routeIs('dashboard.*') || ! $request->isMethod('GET')) {
            return;
        }

        Session::put(self::SESSION_KEY, [
            'user_id' => (string) $admin->getKey(),
            'url' => $request->getRequestUri(),
        ]);
    }

    public function destination(Request $request, User $admin, ?string $intended = null): string
    {
        $remembered = Session::pull(self::SESSION_KEY);

        if ($this->isDashboardUrl($request, $intended)) {
            return $intended;
        }

        if (
            is_array($remembered)
            && ($remembered['user_id'] ?? null) === (string) $admin->getKey()
            && $this->isDashboardUrl($request, $remembered['url'] ?? null)
        ) {
            return url($remembered['url']);
        }

        return route('dashboard.index');
    }

    private function isDashboardUrl(Request $request, mixed $url): bool
    {
        if (! is_string($url) || $url === '' || str_starts_with($url, '//')) {
            return false;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return false;
        }

        if (isset($parts['host']) && strtolower($parts['host']) !== strtolower($request->getHost())) {
            return false;
        }

        if (isset($parts['scheme']) && strtolower($parts['scheme']) !== strtolower($request->getScheme())) {
            return false;
        }

        $urlPort = $parts['port'] ?? match (strtolower($parts['scheme'] ?? $request->getScheme())) {
            'https' => 443,
            default => 80,
        };

        if (isset($parts['host']) && $urlPort !== $request->getPort()) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $path = $parts['path'] ?? '';

        return $path === '/dashboard' || str_starts_with($path, '/dashboard/');
    }
}
