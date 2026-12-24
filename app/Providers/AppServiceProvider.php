<?php

namespace App\Providers;

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Channels\DatabaseChannel;
use App\Observers\OrderObserver;
use App\Observers\UserObserver;
use App\Policies\OrderPolicy;
use App\Policies\ProductPolicy;
use App\Policies\UserPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Channels\DatabaseChannel as BaseDatabaseChannel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BaseDatabaseChannel::class, DatabaseChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config()->set('livewire.navigate.progress_bar_color', 'var(--ui-primary)');

        $this->configureDefaults();
        $this->configureRateLimiting();

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);

        User::observe(UserObserver::class);
        Order::observe(OrderObserver::class);

        Livewire::addPersistentMiddleware([
            EnsureUserIsAdmin::class,
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure the application's named rate limiters.
     */
    protected function configureRateLimiting(): void
    {
        $decayMinutes = (int) config('auth.login_throttle.decay_minutes', 1);

        RateLimiter::for('admin-login', function (Request $request) use ($decayMinutes): Limit {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';
            $ip = (string) $request->ip();

            return Limit::perMinute(
                (int) config('auth.login_throttle.email_ip_attempts', 5),
                $decayMinutes,
            )->by($email.'|'.$ip);
        });

        RateLimiter::for('admin-login-ip', function (Request $request) use ($decayMinutes): Limit {
            return Limit::perMinute(
                (int) config('auth.login_throttle.ip_attempts', 20),
                $decayMinutes,
            )->by((string) $request->ip());
        });

        RateLimiter::for('customer-login', function (Request $request) use ($decayMinutes): Limit {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';
            $ip = (string) $request->ip();

            return Limit::perMinute(
                (int) config('auth.customer_login_throttle.email_ip_attempts', 5),
                $decayMinutes,
            )->by($email.'|'.$ip);
        });

        RateLimiter::for('customer-login-ip', function (Request $request) use ($decayMinutes): Limit {
            return Limit::perMinute(
                (int) config('auth.customer_login_throttle.ip_attempts', 20),
                $decayMinutes,
            )->by((string) $request->ip());
        });
    }
}
