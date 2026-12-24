<?php

namespace App\Notifications;

use App\Enums\OrderStatus;

class OrderStatusChangedNotification extends ApplicationNotification
{
    public function __construct(
        public string $orderNumber,
        public OrderStatus $status,
        public ?string $orderId = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $labels = [
            OrderStatus::Pending->value => [
                'title' => 'الطلب قيد الانتظار',
                'message' => "الطلب {$this->orderNumber} بانتظار إتمام الدفع.",
                'icon' => 'clock',
                'tone' => 'warning',
            ],
            OrderStatus::Paid->value => [
                'title' => 'تم الدفع',
                'message' => "تم تأكيد الدفعة للطلب {$this->orderNumber}.",
                'icon' => 'check-circle',
                'tone' => 'success',
            ],
            OrderStatus::Cancelled->value => [
                'title' => 'تم إلغاء الطلب',
                'message' => "تم إلغاء الطلب {$this->orderNumber}.",
                'icon' => 'alert-circle',
                'tone' => 'warning',
            ],
            OrderStatus::PartiallyRefunded->value => [
                'title' => 'استرداد جزئي',
                'message' => "تم استرداد جزء من مبلغ الطلب {$this->orderNumber}.",
                'icon' => 'rotate-ccw',
                'tone' => 'info',
            ],
            OrderStatus::Refunded->value => [
                'title' => 'تم الاسترداد',
                'message' => "تم استرداد مبلغ الطلب {$this->orderNumber} بالكامل.",
                'icon' => 'check-circle',
                'tone' => 'success',
            ],
        ];

        return $this->payload(array_merge($labels[$this->status->value], [
            'order_id' => $this->orderId,
            'order_number' => $this->orderNumber,
            'route' => $this->orderId !== null ? 'orders.show' : 'profile.show',
            'route_parameters' => $this->orderId !== null ? ['order' => $this->orderId] : [],
        ]));
    }
}
