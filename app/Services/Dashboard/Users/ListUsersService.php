<?php

namespace App\Services\Dashboard\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListUsersService
{
    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function handle(string $search, ?UserRole $role, bool $trashed, int $perPage = 10): LengthAwarePaginator
    {
        return User::query()
            ->when($trashed, fn ($query) => $query->onlyTrashed())
            ->when($role !== null, fn ($query) => $query->where('role', $role))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);
    }
}
