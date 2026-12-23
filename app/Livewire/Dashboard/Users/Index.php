<?php

namespace App\Livewire\Dashboard\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Dashboard\Users\DeleteUserService;
use App\Services\Dashboard\Users\ForceDeleteUserService;
use App\Services\Dashboard\Users\ListUsersService;
use App\Services\Dashboard\Users\RestoreUserService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'role', except: '')]
    public string $appliedRole = '';

    public string $role = '';

    #[Url(as: 'tab', except: 'active')]
    public string $tab = 'active';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', User::class);

        $this->role = $this->appliedRole;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        unset($this->users);
    }

    public function updatedTab(): void
    {
        $this->resetPage();
        unset($this->users);
    }

    public function applyFilters(): void
    {
        $this->search = trim($this->search);
        $this->appliedRole = $this->role;
        $this->resetPage();
        unset($this->users);
    }

    public function search(): void
    {
        $this->applyFilters();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->role = '';
        $this->appliedRole = '';
        $this->resetPage();
        unset($this->users);
    }

    public function deleteUser(string $userId, DeleteUserService $service): void
    {
        $user = User::query()->findOrFail($userId);
        $actor = $this->admin();

        $this->authorizeForUser($actor, 'delete', $user);

        try {
            $service->handle($user, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحذف', message: $exception->getMessage());

            throw $exception;
        }

        unset($this->users);

        $this->dispatch('toast', type: 'success', title: 'تم الحذف', message: 'تم حذف المستخدم بنجاح.');
    }

    public function restoreUser(string $userId, RestoreUserService $service): void
    {
        $user = User::onlyTrashed()->findOrFail($userId);

        $this->authorizeForUser($this->admin(), 'restore', $user);

        $service->handle($user);

        unset($this->users);

        $this->dispatch('toast', type: 'success', title: 'تمت الاستعادة', message: 'تمت استعادة المستخدم بنجاح.');
    }

    public function forceDeleteUser(string $userId, ForceDeleteUserService $service): void
    {
        $user = User::onlyTrashed()->findOrFail($userId);
        $actor = $this->admin();

        $this->authorizeForUser($actor, 'forceDelete', $user);

        try {
            $service->handle($user, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحذف النهائي', message: $exception->getMessage());

            throw $exception;
        }

        unset($this->users);

        $this->dispatch('toast', type: 'success', title: 'تم الحذف النهائي', message: 'تم حذف المستخدم نهائيا.');
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return app(ListUsersService::class)->handle(
            search: trim($this->search),
            role: $this->appliedRole !== '' ? UserRole::tryFrom($this->appliedRole) : null,
            trashed: $this->tab === 'deleted',
        );
    }

    public function render(): View
    {
        return view('livewire.dashboard.users.index');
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
