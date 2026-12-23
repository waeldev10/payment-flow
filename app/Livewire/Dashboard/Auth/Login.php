<?php

namespace App\Livewire\Dashboard\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\Auth\AuthenticateUserService;
use App\Services\Auth\LoginThrottle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(LoginThrottle $throttle, AuthenticateUserService $auth): void
    {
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

        $storefrontUser = Auth::guard('web')->user();

        if ($storefrontUser instanceof User && ! $storefrontUser->is($user)) {
            $throttle->hit($request);
            $this->reset('password');

            $message = __('auth.dashboard_identity_mismatch');

            $this->dispatch('toast', type: 'error', title: 'تعذر تسجيل الدخول', message: $message);

            throw ValidationException::withMessages([
                'email' => $message,
            ]);
        }

        $auth->login('admin', $user, $this->remember);

        $throttle->clear($request);

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'مرحبا بعودتك',
            'message' => 'تم تسجيل الدخول بنجاح.',
        ]);

        $this->redirectIntended(route('dashboard.index'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.dashboard.auth.login');
    }
}
