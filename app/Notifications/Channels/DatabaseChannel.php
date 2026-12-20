<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\DatabaseChannel as BaseDatabaseChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class DatabaseChannel extends BaseDatabaseChannel
{
  
    protected function buildPayload($notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);
        $payload['id'] = is_string($payload['id']) && Str::isUlid($payload['id'])
            ? $payload['id']
            : (string) Str::ulid();

        return $payload;
    }
}
