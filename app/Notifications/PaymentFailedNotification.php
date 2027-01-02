<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class PaymentFailedNotification extends ApplicationNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $orderNumber,
        public bool $admin = false,
        public ?string $orderId = null,
        public ?string $paymentNumber = null,
        public int $amount = 0,
        public string $currency = '',
    ) {}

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
    public function toArray(object $notifiable): array
    {
        if ($this->admin) {
            return $this->payload([
                'title' => 'فشل عملية دفع',
                'message' => "فشلت محاولة الدفع للطلب {$this->orderNumber}. يرجى مراجعة حالة المحاولة.",
                'icon' => 'alert-circle',
                'tone' => 'danger',
                'route' => 'dashboard.payments.index',
                'order_number' => $this->orderNumber,
                'payment_number' => $this->paymentNumber,
                'status' => 'failed',
            ]);
        }

        return $this->payload([
            'title' => 'تعذر إتمام الدفع',
            'message' => "لم تكتمل عملية الدفع للطلب {$this->orderNumber}. يمكنك المحاولة مرة أخرى.",
            'icon' => 'x-circle',
            'tone' => 'danger',
            'route' => $this->orderId ? 'orders.show' : 'profile.show',
            'route_parameters' => $this->orderId ? ['order' => $this->orderId] : [],
            'order_number' => $this->orderNumber,
            'payment_number' => $this->paymentNumber,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => 'failed',
        ]);
    }
}
