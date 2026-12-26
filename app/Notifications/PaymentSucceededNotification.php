<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentSucceededNotification extends ApplicationNotification implements ShouldQueue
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

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('payments.email_subject', ['order' => $this->orderNumber]))
            ->greeting(__('payments.email_greeting'))
            ->line(__('payments.email_confirmed', ['order' => $this->orderNumber]))
            ->line(__('payments.email_reference', ['payment' => $this->paymentNumber]))
            ->line(__('payments.email_amount', [
                'amount' => number_format($this->amount / 100, 2),
                'currency' => $this->currency,
            ]))
            ->action(__('payments.view_order'), route('orders.show', $this->orderId))
            ->line(__('payments.email_footer'));
    }
}
