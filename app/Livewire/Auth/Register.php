<?php

namespace App\Livewire\Auth;

use App\Enums\UserRole;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\Auth\AuthenticateUserService;
use App\Services\Users\CreateUserService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function register(CreateUserService $service, AuthenticateUserService $auth): void
    {
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate((new RegisterRequest)->rules());

        $user = $service->handle(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
            role: UserRole::Customer,
        );

        $auth->login('web', $user);

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'مرحبا بك',
            'message' => 'تم إنشاء حسابك وتفعيله بنجاح.',
        ]);

        $intended = session()->pull('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;
        $destination = is_string($path)
            && ! str_starts_with($path, '/dashboard')
            && ! str_starts_with($path, '/admin')
                ? $intended
                : route('profile.show');

        $this->redirect($destination, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.auth.register');
    }
}
