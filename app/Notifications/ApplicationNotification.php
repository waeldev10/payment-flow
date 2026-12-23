<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

abstract class ApplicationNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    abstract public function toArray(object $notifiable): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function payload(array $payload): array
    {
        return array_merge([
            'title' => 'إشعار',
            'message' => '',
            'icon' => 'bell',
            'tone' => 'info',
            'route' => null,
            'route_parameters' => [],
        ], $payload);
    }
}
