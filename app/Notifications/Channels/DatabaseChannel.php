<?php

namespace App\Notifications\Channels;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\Channels\DatabaseChannel as BaseDatabaseChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class DatabaseChannel extends BaseDatabaseChannel
{
    public function send($notifiable, Notification $notification)
    {
        try {
            return parent::send($notifiable, $notification);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $notifiable->routeNotificationFor('database', $notification)
                ->withTrashed()->whereKey($notification->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);
        $payload['id'] = is_string($payload['id']) && Str::isUlid($payload['id'])
            ? $payload['id']
            : (string) Str::ulid();

        return $payload;
    }
}
