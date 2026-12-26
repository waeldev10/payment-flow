<?php

namespace App\Contracts\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

interface NotificationDelivery
{
    public function send(User $recipient, Notification $notification): void;
}
