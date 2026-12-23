<?php

namespace App\Livewire\Dashboard\Profile;

use App\Http\Requests\Dashboard\Profile\UpdatePasswordRequest;
use App\Models\User;
use App\Services\Dashboard\Profile\UpdatePasswordService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class UpdatePassword extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = $this->admin();

        $this->authorizeForUser($user, 'update', $user);
    }

    public function save(UpdatePasswordService $service): void
    {
        $user = $this->admin();

        $this->authorizeForUser($user, 'update', $user);

        $validated = $this->validate((new UpdatePasswordRequest)->rulesForGuard('admin'));

        $service->handle(
            user: $user,
            password: $validated['password'],
        );

        $this->reset(['current_password', 'password', 'password_confirmation']);

        $this->dispatch('toast', type: 'success', title: 'تم التحديث', message: 'تم تحديث كلمة المرور.');
    }

    public function render(): View
    {
        return view('livewire.dashboard.profile.update-password');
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
