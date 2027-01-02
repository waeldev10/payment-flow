<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\OrderPaidMail;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendOrderPaidEmailService
{
    public function handle(string $orderId): void
    {
        $order = Order::query()
            ->with('user')
            ->whereKey($orderId)
            ->first();

        if ($order === null || $order->status !== OrderStatus::Paid) {
            return;
        }

        $email = trim((string) $order->customer_email);

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Log::warning('Order paid email skipped because the customer email is invalid.', [
                'order_id' => $orderId,
            ]);

            return;
        }

        $customerName = trim((string) ($order->user?->name ?? ''));
        $paymentNumber = $order->payments()
            ->withTrashed()
            ->where('status', PaymentStatus::Succeeded)
            ->orderByDesc('paid_at')
            ->orderByDesc('created_at')
            ->value('payment_number')
            ?? $order->payments()
                ->withTrashed()
                ->orderByDesc('created_at')
                ->value('payment_number');

        $formattedTotal = number_format($order->total_amount / 100, 2).' '.$order->currency;

        $mail = new OrderPaidMail(
            orderNumber: (string) $order->order_number,
            customerName: $customerName !== '' ? $customerName : null,
            formattedTotal: $formattedTotal,
            paymentNumber: $paymentNumber !== null ? (string) $paymentNumber : null,
        );

        try {
            Mail::to($email)->queue($mail);
        } catch (Throwable $exception) {
            Log::warning('Order paid email could not be queued.', [
                'order_id' => $orderId,
                'exception_type' => $exception::class,
            ]);
        }
    }
}
