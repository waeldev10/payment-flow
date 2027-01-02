<?php

namespace App\Services\Dashboard\Payments;

use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ForceDeleteWebhookEventService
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

            if ($target->payment_attempt_id !== null || $target->refund_id !== null) {
                throw ValidationException::withMessages([
                    'webhook_event' => __('payments.webhook_force_delete_has_links'),
                ]);
            }

            try {
                if (! $target->forceDelete()) {
                    throw new RuntimeException('Unable to permanently delete the webhook event.');
                }
            } catch (QueryException) {
                throw ValidationException::withMessages([
                    'webhook_event' => __('payments.webhook_force_delete_blocked'),
                ]);
            }
        });
    }
}
