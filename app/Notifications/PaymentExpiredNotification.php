<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentExpiredNotification extends ApplicationNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public string $paymentNumber,
        public int $amount,
        public string $currency,
        public ?string $recipientEmail = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload([
            'title' => 'انتهت جلسة الدفع',
            'message' => "انتهت مهلة الدفع للطلب {$this->orderNumber}. يمكنك بدء محاولة دفع جديدة.",
            'icon' => 'clock',
            'tone' => 'warning',
            'route' => 'orders.show',
            'route_parameters' => ['order' => $this->orderId],
            'order_number' => $this->orderNumber,
            'payment_number' => $this->paymentNumber,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => 'expired',
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('payments.email_expired_subject', ['order' => $this->orderNumber]))
            ->greeting(__('payments.email_greeting'))
            ->line(__('payments.email_expired', ['order' => $this->orderNumber]))
            ->line(__('payments.email_reference', ['payment' => $this->paymentNumber]))
            ->line(__('payments.email_amount', [
                'amount' => number_format($this->amount / 100, 2),
                'currency' => $this->currency,
            ]))
            ->action(__('payments.view_order'), route('orders.show', $this->orderId))
            ->line(__('payments.email_footer'));
    }
}
