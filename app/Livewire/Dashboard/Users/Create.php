<?php

namespace App\Livewire\Dashboard\Users;

use App\Enums\UserRole;
use App\Http\Requests\Dashboard\Users\StoreUserRequest;
use App\Models\User;
use App\Services\Users\CreateUserService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;

class Create extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $role = 'customer';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'create', User::class);
    }

    public function save(CreateUserService $service): void
    {
        $this->authorizeForUser($this->admin(), 'create', User::class);

        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate((new StoreUserRequest)->rules());

        $service->handle(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
            role: UserRole::from($validated['role']),
        );

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الإنشاء',
            'message' => 'تم إنشاء المستخدم بنجاح.',
        ]);

        $this->redirect(route('dashboard.users.index'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.dashboard.users.create');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
