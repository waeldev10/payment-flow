<?php

namespace App\Notifications;

class PaymentActivityNotification extends ApplicationNotification
{
    public function __construct(
        public string $operation,
        public ?string $paymentId = null,
        public ?string $paymentNumber = null,
        public ?string $orderId = null,
        public ?string $orderNumber = null,
        public ?string $gatewayName = null,
        public ?string $webhookEventId = null,
        public ?string $webhookEventType = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        [$title, $message, $icon, $tone, $route, $routeParameters] = match ($this->operation) {
            'succeeded' => [
                'نجاح عملية دفع',
                "تم تأكيد دفع الطلب {$this->orderNumber} برقم الدفع {$this->paymentNumber}.",
                'check-circle',
                'success',
                $this->paymentId !== null ? 'dashboard.payments.show' : 'dashboard.payments.index',
                $this->paymentId !== null ? ['payment' => $this->paymentId] : [],
            ],
            'failed' => [
                'فشل عملية دفع',
                "فشلت عملية الدفع للطلب {$this->orderNumber} برقم الدفع {$this->paymentNumber}.",
                'alert-circle',
                'danger',
                $this->paymentId !== null ? 'dashboard.payments.show' : 'dashboard.payments.index',
                $this->paymentId !== null ? ['payment' => $this->paymentId] : [],
            ],
            'expired' => [
                'انتهاء جلسة دفع',
                "انتهت جلسة الدفع للطلب {$this->orderNumber} برقم الدفع {$this->paymentNumber}.",
                'clock',
                'warning',
                $this->paymentId !== null ? 'dashboard.payments.show' : 'dashboard.payments.index',
                $this->paymentId !== null ? ['payment' => $this->paymentId] : [],
            ],
            'webhook_failed' => [
                'فشل معالجة ويب هوك',
                "تعذرت معالجة حدث الويب هوك {$this->webhookEventType} من بوابة {$this->gatewayName}.",
                'alert-circle',
                'danger',
                $this->webhookEventId !== null ? 'dashboard.gateways.webhooks.show' : 'dashboard.gateways.webhooks',
                $this->webhookEventId !== null ? ['event' => $this->webhookEventId] : [],
            ],
            default => [
                'تحديث عملية دفع',
                'حدث تحديث لعملية دفع في النظام.',
                'credit-card',
                'info',
                'dashboard.payments.index',
                [],
            ],
        };

        return $this->payload([
            'operation' => $this->operation,
            'payment_id' => $this->paymentId,
            'payment_number' => $this->paymentNumber,
            'order_id' => $this->orderId,
            'order_number' => $this->orderNumber,
            'gateway_name' => $this->gatewayName,
            'webhook_event_id' => $this->webhookEventId,
            'webhook_event_type' => $this->webhookEventType,
            'status' => $this->operation,
            'title' => $title,
            'message' => $message,
            'icon' => $icon,
            'tone' => $tone,
            'route' => $route,
            'route_parameters' => $routeParameters,
        ]);
    }
}
