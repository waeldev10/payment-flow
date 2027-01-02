<?php

namespace App\Services\Payments;

class PaymentToast
{
    /**
     * @return array{type: string, title: string, message: string}
     */
    public function initiated(): array
    {
        return [
            'type' => 'success',
            'title' => __('payments.toasts.initiated_title'),
            'message' => __('payments.toasts.initiated_message'),
        ];
    }

    /**
     * @return array{type: string, title: string, message: string}
     */
    public function pending(): array
    {
        return [
            'type' => 'info',
            'title' => __('payments.toasts.pending_title'),
            'message' => __('payments.toasts.pending_message'),
        ];
    }

    /**
     * @return array{type: string, title: string, message: string}
     */
    public function outcome(string $outcome): array
    {
        return match ($outcome) {
            'succeeded' => [
                'type' => 'success',
                'title' => __('payments.toasts.succeeded_title'),
                'message' => __('payments.return_outcome.succeeded'),
            ],
            'processing' => [
                'type' => 'info',
                'title' => __('payments.toasts.processing_title'),
                'message' => __('payments.return_outcome.processing'),
            ],
            'cancelled' => [
                'type' => 'info',
                'title' => __('payments.toasts.cancelled_title'),
                'message' => __('payments.return_outcome.cancelled'),
            ],
            'failed' => [
                'type' => 'error',
                'title' => __('payments.toasts.failed_title'),
                'message' => __('payments.return_outcome.failed'),
            ],
            'expired' => [
                'type' => 'warning',
                'title' => __('payments.toasts.expired_title'),
                'message' => __('payments.return_outcome.expired'),
            ],
            default => [
                'type' => 'info',
                'title' => __('payments.toasts.processing_title'),
                'message' => __('payments.return_outcome.processing'),
            ],
        };
    }

    /**
     * @return array{type: string, title: string, message: string}
     */
    public function error(string $message): array
    {
        return [
            'type' => 'error',
            'title' => __('payments.toasts.error_title'),
            'message' => $message !== '' ? $message : __('payments.provider_status_unavailable'),
        ];
    }
}
