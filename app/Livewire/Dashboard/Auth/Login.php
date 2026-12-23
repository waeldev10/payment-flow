<?php

namespace App\Livewire\Dashboard\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\Auth\AuthenticateUserService;
use App\Services\Auth\DashboardIdentitySynchronizer;
use App\Services\Auth\DashboardReturnLocation;
use App\Services\Auth\LoginThrottle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function mount(DashboardIdentitySynchronizer $synchronizer): void
    {
        if (session()->has('dashboard_logout_marker')) {
            return;
        }

        if ($synchronizer->storefrontAdmin() !== null) {
            $synchronizer->synchronize();

            $this->redirectToDashboardIntended($synchronizer->storefrontAdmin());
        }
    }

    public function login(
        LoginThrottle $throttle,
        AuthenticateUserService $auth,
        DashboardIdentitySynchronizer $synchronizer,
        DashboardReturnLocation $returnLocation,
    ): void {
        if (! session()->has('dashboard_logout_marker') && $synchronizer->storefrontAdmin() !== null) {
            $synchronizer->synchronize();

            session()->flash('toast', [
                'type' => 'success',
                'title' => 'مرحبا بعودتك',
                'message' => 'تم تسجيل الدخول بنجاح.',
            ]);

            $this->redirectToDashboardIntended($synchronizer->storefrontAdmin(), $returnLocation);

            return;
        }

        $this->email = Str::lower(trim($this->email));

        $this->validate((new LoginRequest)->rules());

        $request = clone request();
        $request->merge(['email' => $this->email]);

        try {
            $throttle->ensureNotLimited($request);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر تسجيل الدخول', message: $exception->getMessage());

            throw $exception;
        }

        $user = $auth->validateCredentials('admin', $this->email, $this->password);

        if ($user === null) {
            $throttle->hit($request);
            $this->reset('password');

            $message = __('auth.failed');

            $this->dispatch('toast', type: 'error', title: 'تعذر تسجيل الدخول', message: $message);

            throw ValidationException::withMessages([
                'email' => $message,
            ]);
        }

        if (! $user->role->isAdmin()) {
            $throttle->hit($request);
            $this->reset('password');

            $message = __('auth.admin_only');

            $this->dispatch('toast', type: 'error', title: 'تعذر تسجيل الدخول', message: $message);

            throw ValidationException::withMessages([
                'email' => $message,
            ]);
        }

        $auth->login('admin', $user, $this->remember);

        session()->forget('dashboard_logout_marker');

        $throttle->clear($request);

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'مرحبا بعودتك',
            'message' => 'تم تسجيل الدخول بنجاح.',
        ]);

        $this->redirectToDashboardIntended($user, $returnLocation);
    }

    public function render(): View
    {
        return view('livewire.dashboard.auth.login');
    }

    private function redirectToDashboardIntended(?User $user, ?DashboardReturnLocation $returnLocation = null): void
    {
        $intended = session()->pull('url.intended');
        $destination = $user instanceof User
            ? ($returnLocation ?? app(DashboardReturnLocation::class))->destination(request(), $user, is_string($intended) ? $intended : null)
            : route('dashboard.index');

        $this->redirect($destination, navigate: true);
    }
}
