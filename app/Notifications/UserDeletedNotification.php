<?php

namespace App\Notifications;

use App\Enums\UserRole;

class UserDeletedNotification extends ApplicationNotification
{
    public function __construct(
        public string $userId,
        public string $userName,
        public UserRole $userRole,
        public string $deletedAt,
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
            'operation' => 'soft_delete',
            'deleted_at' => $this->deletedAt,
            'title' => 'حذف مستخدم',
            'message' => "تم حذف حساب {$roleLabel} ناعما: {$this->userName}. يمكنك مراجعة قائمة المحذوفين.",
            'icon' => 'trash',
            'tone' => 'warning',
            'route' => 'dashboard.users.index',
            'route_parameters' => ['tab' => 'deleted'],
        ]);
    }
}
