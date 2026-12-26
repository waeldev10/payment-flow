<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\Route;

final class NotificationDestination
{
    /**
     * @var list<string>
     */
    private const ALLOWED = [
        'profile.show',
        'notifications.index',
        'orders.show',
        'dashboard.users.index',
        'dashboard.orders.index',
        'dashboard.orders.show',
        'dashboard.payments.index',
        'dashboard.payments.show',
        'dashboard.gateways.webhooks',
        'dashboard.gateways.webhooks.show',
        'dashboard.refunds.index',
        'dashboard.notifications.index',
    ];

    /**
     * Resolve a validated, local destination URL from notification data.
     *
     * @param  array<string, mixed>  $data
     */
    public static function resolve(array $data, ?User $user = null, ?string $guard = null): ?string
    {
        $route = $data['route'] ?? null;

        if (! is_string($route) || ! in_array($route, self::ALLOWED, true) || ! Route::has($route)) {
            return null;
        }

        if (str_starts_with($route, 'dashboard.')) {
            if ($user === null || ! $user->role->isAdmin()) {
                return null;
            }

            if ($guard !== null && $guard !== 'admin') {
                return null;
            }
        }

        $parameters = $data['route_parameters'] ?? [];

        if (! is_array($parameters)) {
            $parameters = [];
        }

        $safe = [];

        foreach ($parameters as $key => $value) {
            if (is_string($key) && (is_string($value) || is_int($value))) {
                $safe[$key] = $value;
            }
        }

        try {
            return route($route, $safe, false);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
