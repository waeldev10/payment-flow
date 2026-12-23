<?php

namespace App\Observers;

use App\Models\User;
use App\Notifications\NewUserCreatedNotification;
use App\Notifications\UserDeletedNotification;
use App\Notifications\UserPermanentlyDeletedNotification;
use App\Notifications\UserRestoredNotification;
use App\Services\Users\NotifyUserActivity;
use Illuminate\Support\Str;

class UserObserver
{
    public function created(User $user): void
    {
        $id = (string) $user->getKey();
        $name = $user->name;
        $role = $user->role;

        app(NotifyUserActivity::class)->dispatch(
            $id,
            'created',
            fn () => new NewUserCreatedNotification($id, $name, $role),
            $id,
        );
    }

    public function deleted(User $user): void
    {
        if ($user->isForceDeleting()) {
            return;
        }

        $id = (string) $user->getKey();
        $name = $user->name;
        $role = $user->role;
        $deletedAt = $user->deleted_at?->toIso8601String() ?? '';

        app(NotifyUserActivity::class)->dispatch(
            $id,
            'soft_delete',
            fn () => new UserDeletedNotification($id, $name, $role, $deletedAt),
            $id,
        );
    }

    public function restored(User $user): void
    {
        if (! $user->wasChanged('deleted_at')) {
            return;
        }

        $id = (string) $user->getKey();
        $name = $user->name;
        $eventId = (string) Str::ulid();

        app(NotifyUserActivity::class)->dispatch(
            $id,
            'restored',
            fn () => new UserRestoredNotification($id, $name, $eventId),
            $id,
        );
    }

    public function forceDeleted(User $user): void
    {
        $id = (string) $user->getKey();
        $name = $user->name;
        $eventId = $id;

        app(NotifyUserActivity::class)->dispatch(
            $id,
            'permanent_delete',
            fn () => new UserPermanentlyDeletedNotification($id, $name, $eventId),
            $id,
        );
    }
}
