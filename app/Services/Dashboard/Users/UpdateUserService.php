<?php

namespace App\Services\Dashboard\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\UserUpdatedNotification;
use App\Services\Users\NotifyUserActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateUserService
{
    public function handle(User $target, string $name, string $email, UserRole $role, User $actor): User
    {
        return DB::transaction(function () use ($target, $name, $email, $role, $actor): User {
            $locked = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();

            if ($actor->is($locked) && $role !== $locked->role) {
                throw ValidationException::withMessages([
                    'role' => 'لا يمكنك تغيير دور حسابك الحالي.',
                ]);
            }

            if ($locked->role->isAdmin() && ! $role->isAdmin()) {
                $otherAdmins = User::query()
                    ->where('role', UserRole::Admin)
                    ->whereKeyNot($locked->getKey())
                    ->lockForUpdate()
                    ->count();

                if ($otherAdmins === 0) {
                    throw ValidationException::withMessages([
                        'role' => 'لا يمكن تغيير دور آخر مدير في النظام.',
                    ]);
                }
            }

            $locked->fill([
                'name' => $name,
                'email' => $email,
                'role' => $role,
            ]);

            if ($locked->isDirty(['name', 'email', 'role']) && $locked->save()) {
                $id = (string) $locked->getKey();
                $name = $locked->name;
                $eventId = (string) Str::ulid();

                app(NotifyUserActivity::class)->dispatch(
                    $id,
                    'updated',
                    fn () => new UserUpdatedNotification($id, $name, $eventId),
                    (string) $actor->getKey(),
                );
            }

            return $locked;
        });
    }
}
