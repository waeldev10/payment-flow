<?php

namespace App\Notifications;

class UserRestoredNotification extends ApplicationNotification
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
            'operation' => 'restored',
            'title' => 'استعادة مستخدم',
            'message' => "تمت استعادة حساب المستخدم: {$this->userName}.",
            'icon' => 'user-plus',
            'tone' => 'success',
            'route' => 'dashboard.users.index',
        ]);
    }
}
