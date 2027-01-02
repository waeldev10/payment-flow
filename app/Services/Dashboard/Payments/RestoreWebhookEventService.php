<?php

namespace App\Services\Dashboard\Payments;

use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RestoreWebhookEventService
{
    public function handle(WebhookEvent $event, User $actor): void
    {
        if (! $actor->role->isAdmin()) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($event): void {
            $target = WebhookEvent::onlyTrashed()
                ->whereKey($event->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $target->restore()) {
                throw new RuntimeException('Unable to restore the webhook event.');
            }
        });
    }
}
