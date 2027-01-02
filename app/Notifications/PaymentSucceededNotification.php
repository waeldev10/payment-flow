<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class PaymentSucceededNotification extends ApplicationNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public string $paymentNumber,
        public int $amount,
        public string $currency,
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
        return $this->payload([
            'title' => 'تأكيد الدفع',
            'message' => "تم دفع الطلب {$this->orderNumber} بنجاح.",
            'icon' => 'check-circle',
            'tone' => 'success',
            'route' => 'orders.show',
            'route_parameters' => ['order' => $this->orderId],
            'order_number' => $this->orderNumber,
            'payment_number' => $this->paymentNumber,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => 'succeeded',
        ]);
    }
}
