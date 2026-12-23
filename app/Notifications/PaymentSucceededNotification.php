<?php

namespace App\Notifications;

class PaymentSucceededNotification extends ApplicationNotification
{
    /**
     * @param  array{order_number?: string}  $extra
     */
    public function __construct(
        public string $orderNumber,
        public array $extra = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload([
            'title' => 'تم استلام الدفعة',
            'message' => "تمت عملية الدفع للطلب {$this->orderNumber} بنجاح.",
            'icon' => 'check-circle',
            'tone' => 'success',
            'route' => 'profile.show',
        ]);
    }
}
