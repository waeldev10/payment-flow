<?php

namespace App\Services\Auth;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LoginThrottle
{
    protected function emailLimiter(): string
    {
        return 'admin-login';
    }

    protected function ipLimiter(): string
    {
        return 'admin-login-ip';
    }

    public function ensureNotLimited(Request $request): void
    {
        foreach ($this->limits($request) as $limit) {
            if (RateLimiter::tooManyAttempts($limit['key'], $limit['max'])) {
                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($limit['key'])]),
                ]);
            }
        }
    }

    public function hit(Request $request): void
    {
        foreach ($this->limits($request) as $limit) {
            RateLimiter::hit($limit['key'], $limit['decay']);
        }
    }

    public function clear(Request $request): void
    {
        $limit = $this->resolveLimit($this->emailLimiter(), $request);

        RateLimiter::clear($limit['key']);
    }

    /**
     * @return array<int, array{key: string, max: int, decay: int}>
     */
    private function limits(Request $request): array
    {
        return [
            $this->resolveLimit($this->emailLimiter(), $request),
            $this->resolveLimit($this->ipLimiter(), $request),
        ];
    }

    /**
     * @return array{key: string, max: int, decay: int}
     */
    private function resolveLimit(string $name, Request $request): array
    {
        $limiter = RateLimiter::limiter($name);

        if ($limiter === null) {
            throw new RuntimeException("Rate limiter [{$name}] is not defined.");
        }

        $limit = $limiter($request);

        if (! $limit instanceof Limit) {
            throw new RuntimeException("Rate limiter [{$name}] must return a Limit instance.");
        }

        return [
            'key' => md5($name.$limit->key),
            'max' => $limit->maxAttempts,
            'decay' => $limit->decaySeconds,
        ];
    }
}
