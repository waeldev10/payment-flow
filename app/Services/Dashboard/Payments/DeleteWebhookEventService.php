<?php

namespace App\Services\Dashboard\Payments;

use App\Enums\WebhookEventStatus;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteWebhookEventService
{
    public function canDelete(WebhookEvent $event): bool
    {
        if ($event->trashed()) {
            return false;
        }

        return ! in_array($event->status->value, [WebhookEventStatus::Pending->value, WebhookEventStatus::Processing->value], true);
    }

    public function handle(WebhookEvent $event, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $event);

        DB::transaction(function () use ($event): void {
            $target = WebhookEvent::query()
                ->whereKey($event->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canDelete($target)) {
                throw ValidationException::withMessages([
                    'webhook_event' => __('payments.webhook_delete_blocked'),
                ]);
            }

            if (! $target->delete()) {
                throw new RuntimeException('Unable to soft delete the webhook event.');
            }
        });
    }
}
