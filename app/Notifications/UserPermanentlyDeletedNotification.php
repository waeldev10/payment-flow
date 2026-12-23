<?php

namespace App\Notifications;

class UserPermanentlyDeletedNotification extends ApplicationNotification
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
            'operation' => 'permanent_delete',
            'title' => 'حذف مستخدم نهائيا',
            'message' => "تم حذف حساب المستخدم نهائيا: {$this->userName}.",
            'icon' => 'trash',
            'tone' => 'warning',
            'route' => 'dashboard.users.index',
        ]);
    }
}
