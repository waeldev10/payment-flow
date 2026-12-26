<?php

namespace App\Notifications;

class OrderActivityNotification extends ApplicationNotification
{
    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public string $customerId,
        public string $customerName,
        public string $customerEmail,
        public string $operation,
        public string $eventId,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        [$title, $message, $icon, $tone, $route, $routeParameters] = match ($this->operation) {
            'created' => [
                'طلب جديد',
                "أنشأ العميل {$this->customerName} طلباً جديداً رقم {$this->orderNumber}.",
                'shopping-bag',
                'info',
                'dashboard.orders.show',
                ['order' => $this->orderId],
            ],
            'cancelled' => [
                'إلغاء طلب',
                "تم إلغاء الطلب {$this->orderNumber} للعميل {$this->customerName}.",
                'x-circle',
                'warning',
                'dashboard.orders.show',
                ['order' => $this->orderId],
            ],
            'soft_delete' => [
                'حذف طلب',
                "نُقل الطلب {$this->orderNumber} للعميل {$this->customerName} إلى قائمة الطلبات المحذوفة.",
                'trash',
                'warning',
                'dashboard.orders.index',
                ['tab' => 'deleted'],
            ],
            'restored' => [
                'استعادة طلب',
                "تمت استعادة الطلب {$this->orderNumber} للعميل {$this->customerName}.",
                'rotate-ccw',
                'success',
                'dashboard.orders.show',
                ['order' => $this->orderId],
            ],
            'permanent_delete' => [
                'حذف طلب نهائياً',
                "تم حذف الطلب {$this->orderNumber} للعميل {$this->customerName} نهائياً.",
                'trash',
                'warning',
                'dashboard.orders.index',
                [],
            ],
            default => [
                'تحديث طلب',
                "حدث تغيير للطلب {$this->orderNumber}.",
                'shopping-bag',
                'info',
                'dashboard.orders.index',
                [],
            ],
        };

        return $this->payload([
            'order_id' => $this->orderId,
            'order_number' => $this->orderNumber,
            'customer_id' => $this->customerId,
            'customer_name' => $this->customerName,
            'customer_email' => $this->customerEmail,
            'operation' => $this->operation,
            'event_id' => $this->eventId,
            'title' => $title,
            'message' => $message,
            'icon' => $icon,
            'tone' => $tone,
            'route' => $route,
            'route_parameters' => $routeParameters,
        ]);
    }
}
