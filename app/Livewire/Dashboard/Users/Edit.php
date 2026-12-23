<?php

namespace App\Livewire\Dashboard\Users;

use App\Enums\UserRole;
use App\Http\Requests\Dashboard\Users\UpdateUserRequest;
use App\Models\User;
use App\Services\Dashboard\Users\UpdateUserService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Edit extends Component
{
    #[Locked]
    public string $userId = '';

    /**
     * @var array<string, string>
     */
    #[Locked]
    public array $filters = [];

    public string $name = '';

    public string $email = '';

    public string $role = 'customer';

    /**
     * @param  array<string, mixed>  $filters
     */
    public function mount(User $user, array $filters = []): void
    {
        $this->authorizeForUser($this->admin(), 'update', $user);

        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role->value;

        $this->filters = array_filter(
            [
                'q' => (string) ($filters['q'] ?? ''),
                'role' => (string) ($filters['role'] ?? ''),
                'tab' => (string) ($filters['tab'] ?? ''),
            ],
            fn (string $value): bool => $value !== '',
        );
    }

    public function save(UpdateUserService $service): void
    {
        $user = User::query()->findOrFail($this->userId);
        $actor = $this->admin();

        $this->authorizeForUser($actor, 'update', $user);

        $this->email = Str::lower(trim($this->email));

        $isSelf = $actor->is($user);

        if ($isSelf && $this->role !== $user->role->value) {
            $exception = ValidationException::withMessages([
                'role' => 'لا يمكنك تغيير دور حسابك من هذا النموذج.',
            ]);

            $this->dispatch('toast', type: 'error', title: 'تعذر الحفظ', message: $exception->getMessage());

            throw $exception;
        }

        $validated = $this->validate((new UpdateUserRequest)->rulesFor($user->id, ! $isSelf));

        try {
            $service->handle(
                target: $user,
                name: $validated['name'],
                email: $validated['email'],
                role: $isSelf ? $user->role : UserRole::from($validated['role']),
                actor: $actor,
            );
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحفظ', message: $exception->getMessage());

            throw $exception;
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الحفظ',
            'message' => 'تم تحديث بيانات المستخدم بنجاح.',
        ]);

        $this->redirect(route('dashboard.users.index', $this->filters), navigate: true);
    }

    #[Computed]
    public function selfTarget(): bool
    {
        return $this->userId === (string) Auth::guard('admin')->id();
    }

    public function render(): View
    {
        return view('livewire.dashboard.users.edit');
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
