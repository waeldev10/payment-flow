<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderPaidMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $orderNumber,
        public ?string $customerName,
        public string $formattedTotal,
        public ?string $paymentNumber = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('orders.paid_email.subject', ['order' => $this->orderNumber]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.order-paid',
        );
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 30, 60];
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Order paid email delivery failed permanently.', [
            'order_number' => $this->orderNumber,
            'payment_number' => $this->paymentNumber,
            'exception_type' => $exception::class,
        ]);
    }
}
