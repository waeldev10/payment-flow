<?php

namespace App\Services\Dashboard\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteUserService
{
    public function handle(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor): void {
            $target = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($target->is($actor)) {
                throw ValidationException::withMessages([
                    'user' => 'لا يمكنك حذف حسابك الحالي.',
                ]);
            }

            if ($target->role->isAdmin()) {
                $otherAdmins = User::query()
                    ->where('role', UserRole::Admin)
                    ->whereKeyNot($target->getKey())
                    ->lockForUpdate()
                    ->count();

                if ($otherAdmins === 0) {
                    throw ValidationException::withMessages([
                        'user' => 'لا يمكن حذف آخر مدير في النظام.',
                    ]);
                }
            }

            $target->delete();
        });
    }
}
