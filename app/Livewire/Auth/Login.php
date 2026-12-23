<?php

namespace App\Livewire\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\AuthenticateUserService;
use App\Services\Auth\CustomerLoginThrottle;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(CustomerLoginThrottle $throttle, AuthenticateUserService $auth): void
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

        $user = $auth->validateCredentials('web', $this->email, $this->password);

        if ($user === null) {
            $throttle->hit($request);
            $this->reset('password');

            $message = __('auth.failed');

            $this->dispatch('toast', type: 'error', title: 'تعذر تسجيل الدخول', message: $message);

            throw ValidationException::withMessages([
                'email' => $message,
            ]);
        }

        $auth->login('web', $user, $this->remember);

        $throttle->clear($request);

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'مرحبا بعودتك',
            'message' => 'تم تسجيل الدخول بنجاح.',
        ]);

        $this->redirectToStorefrontIntended();
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }

    private function redirectToStorefrontIntended(): void
    {
        $intended = session()->pull('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;

        $destination = is_string($path)
            && ! str_starts_with($path, '/dashboard')
            && ! str_starts_with($path, '/admin')
                ? $intended
                : route('profile.show');

        $this->redirect($destination, navigate: true);
    }
}
