<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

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
        public ?string $recipientEmail = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->admin ? ['database'] : ['database', 'mail'];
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

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('payments.email_failed_subject', ['order' => $this->orderNumber]))
            ->greeting(__('payments.email_greeting'))
            ->line(__('payments.email_failed', ['order' => $this->orderNumber]));

        if ($this->paymentNumber !== null) {
            $message->line(__('payments.email_reference', ['payment' => $this->paymentNumber]));
        }

        if ($this->amount > 0 && $this->currency !== '') {
            $message->line(__('payments.email_amount', [
                'amount' => number_format($this->amount / 100, 2),
                'currency' => $this->currency,
            ]));
        }

        if ($this->orderId !== null) {
            $message->action(__('payments.view_order'), route('orders.show', $this->orderId));
        }

        return $message->line(__('payments.email_footer'));
    }
}
