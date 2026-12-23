<?php

namespace App\Notifications;

use App\Enums\UserRole;

class NewUserCreatedNotification extends ApplicationNotification
{
    public function __construct(
        public string $userId,
        public string $userName,
        public UserRole $userRole,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $roleLabel = $this->userRole->isAdmin() ? 'مدير' : 'عميل';

        return $this->payload([
            'user_id' => $this->userId,
            'user_name' => $this->userName,
            'operation' => 'created',
            'title' => 'مستخدم جديد',
            'message' => "تم إنشاء حساب {$roleLabel} جديد: {$this->userName}.",
            'icon' => 'user-plus',
            'tone' => 'info',
            'route' => 'dashboard.users.index',
        ]);
    }
}
