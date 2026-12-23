<?php

namespace App\Notifications;

class UserUpdatedNotification extends ApplicationNotification
{
    public function __construct(
        public string $userId,
        public string $userName,
        public string $eventId,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload([
            'user_id' => $this->userId,
            'user_name' => $this->userName,
            'event_id' => $this->eventId,
            'operation' => 'updated',
            'title' => 'تحديث مستخدم',
            'message' => "تم تحديث بيانات المستخدم: {$this->userName}.",
            'icon' => 'user',
            'tone' => 'info',
            'route' => 'dashboard.users.index',
        ]);
    }
}
