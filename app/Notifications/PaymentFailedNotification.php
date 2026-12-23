<?php

namespace App\Notifications;

class PaymentFailedNotification extends ApplicationNotification
{
    public function __construct(
        public string $orderNumber,
        public bool $admin = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        if ($this->admin) {
            return $this->payload([
                'title' => 'فشل عملية دفع',
                'message' => "فشلت محاولة الدفع للطلب {$this->orderNumber}. يرجى مراجعة حالة المحاولة.",
                'icon' => 'alert-circle',
                'tone' => 'danger',
                'route' => 'dashboard.payments.index',
            ]);
        }

        return $this->payload([
            'title' => 'تعذر إتمام الدفع',
            'message' => "لم تكتمل عملية الدفع للطلب {$this->orderNumber}. يمكنك المحاولة مرة أخرى.",
            'icon' => 'x-circle',
            'tone' => 'danger',
            'route' => 'profile.show',
        ]);
    }
}
