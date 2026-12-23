<?php

namespace App\Services\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\ApplicationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Uid\Ulid;
use Throwable;

class NotifyUserActivity
{
    /**
     * @param  callable(): ApplicationNotification  $notification
     */
    public function dispatch(string $userId, string $event, callable $notification, ?string $excludedId = null): void
    {
        DB::afterCommit(function () use ($userId, $event, $notification, $excludedId): void {
            try {
                $admins = User::query()->where('role', UserRole::Admin->value)
                    ->when($excludedId !== null, fn ($query) => $query->whereKeyNot($excludedId))
                    ->get();

                foreach ($admins as $admin) {
                    try {
                        $message = $notification();
                        $payload = $message->toArray($admin);
                        $identity = implode('|', [
                            $message::class,
                            $userId,
                            $payload['event_id'] ?? $payload['deleted_at'] ?? '',
                            (string) $admin->getKey(),
                        ]);
                        $message->id = (string) Ulid::fromBinary(substr(hash('sha256', $identity, true), 0, 16));
                        $query = $admin->notifications()->withTrashed()->where('type', $message::class)
                            ->where('data->user_id', $userId);

                        if (isset($payload['event_id'])) {
                            $query->where('data->event_id', $payload['event_id']);
                        } elseif (isset($payload['deleted_at'])) {
                            $query->where('data->deleted_at', $payload['deleted_at']);
                        }

                        if (! $query->exists()) {
                            $admin->notify($message);
                        }
                    } catch (Throwable $exception) {
                        Log::warning('User activity notification failed.', [
                            'event' => $event,
                            'user_id' => $userId,
                            'admin_id' => (string) $admin->getKey(),
                            'exception_type' => $exception::class,
                        ]);
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('User activity recipients could not be loaded.', [
                    'event' => $event,
                    'user_id' => $userId,
                    'exception_type' => $exception::class,
                ]);
            }
        });
    }
}
