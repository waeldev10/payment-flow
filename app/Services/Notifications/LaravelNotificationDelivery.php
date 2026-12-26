<?php

namespace App\Services\Notifications;

use App\Contracts\Notifications\NotificationDelivery;
use App\Models\User;
use Illuminate\Notifications\Notification;

class LaravelNotificationDelivery implements NotificationDelivery
{
    public function send(User $recipient, Notification $notification): void
    {
        $recipient->notify($notification);
    }
}
