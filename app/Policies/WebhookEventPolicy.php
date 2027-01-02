<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookEvent;

class WebhookEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin();
    }

    public function view(User $user, WebhookEvent $event): bool
    {
        return $user->role->isAdmin();
    }

    public function delete(User $user, WebhookEvent $event): bool
    {
        return $user->role->isAdmin() && ! $event->trashed();
    }

    public function restore(User $user, WebhookEvent $event): bool
    {
        return $user->role->isAdmin() && $event->trashed();
    }

    public function forceDelete(User $user, WebhookEvent $event): bool
    {
        return $user->role->isAdmin() && $event->trashed();
    }
}
