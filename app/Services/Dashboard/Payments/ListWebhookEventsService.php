<?php

namespace App\Services\Dashboard\Payments;

use App\Enums\WebhookEventStatus;
use App\Models\PaymentGateway;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class ListWebhookEventsService
{
    /**
     * @return array{
     *     events: LengthAwarePaginator<int, WebhookEvent>,
     *     gateways: Collection<int, PaymentGateway>,
     *     filters: array{search: string, status: string, gateway: string, eventType: string},
     *     statistics: array{total: int, pending: int, processed: int, failed: int, ignored: int, retried: int}
     * }
     */
    public function handle(
        string $status,
        string $gatewayId,
        string $eventType,
        int $perPage = 20,
        string $search = '',
        bool $trashed = false,
    ): array {
        $relations = $trashed
            ? [
                'gateway' => fn ($query) => $query->withTrashed()->select(['id', 'name', 'code', 'deleted_at']),
                'paymentAttempt' => fn ($query) => $query->withTrashed()->select(['id', 'payment_id', 'attempt_number', 'gateway_reference', 'deleted_at']),
                'paymentAttempt.payment' => fn ($query) => $query->withTrashed()->select(['id', 'order_id', 'payment_number', 'deleted_at']),
                'paymentAttempt.payment.order' => fn ($query) => $query->withTrashed()->select(['id', 'order_number', 'deleted_at']),
                'refund' => fn ($query) => $query->withTrashed()->select(['id', 'payment_id', 'gateway_refund_id', 'deleted_at']),
                'refund.payment' => fn ($query) => $query->withTrashed()->select(['id', 'order_id', 'payment_number', 'deleted_at']),
                'refund.payment.order' => fn ($query) => $query->withTrashed()->select(['id', 'order_number', 'deleted_at']),
            ]
            : [
                'gateway:id,name,code',
                'paymentAttempt:id,payment_id,attempt_number,gateway_reference',
                'paymentAttempt.payment:id,order_id,payment_number',
                'paymentAttempt.payment.order:id,order_number',
                'refund:id,payment_id,gateway_refund_id',
                'refund.payment:id,payment_number,order_id',
                'refund.payment.order:id,order_number',
            ];

        $events = WebhookEvent::query()
            ->when($trashed, fn ($query) => $query->onlyTrashed())
            ->with($relations)
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';

                $query->where(function ($query) use ($like): void {
                    $query->where('event_id', 'like', $like)
                        ->orWhere('event_type', 'like', $like)
                        ->orWhereHas('paymentAttempt', function ($attemptQuery) use ($like): void {
                            $attemptQuery->withTrashed()->where(function ($attemptQuery) use ($like): void {
                                $attemptQuery->where('gateway_reference', 'like', $like)
                                    ->orWhereHas('payment', function ($paymentQuery) use ($like): void {
                                        $paymentQuery->withTrashed()->where(function ($paymentQuery) use ($like): void {
                                            $paymentQuery->where('payment_number', 'like', $like)
                                                ->orWhereHas('order', fn ($orderQuery) => $orderQuery->withTrashed()->where('order_number', 'like', $like));
                                        });
                                    });
                            });
                        })
                        ->orWhereHas('refund', function ($refundQuery) use ($like): void {
                            $refundQuery->withTrashed()->where(function ($refundQuery) use ($like): void {
                                $refundQuery->where('gateway_refund_id', 'like', $like)
                                    ->orWhereHas('payment', function ($paymentQuery) use ($like): void {
                                        $paymentQuery->withTrashed()->where(function ($paymentQuery) use ($like): void {
                                            $paymentQuery->where('payment_number', 'like', $like)
                                                ->orWhereHas('order', fn ($orderQuery) => $orderQuery->withTrashed()->where('order_number', 'like', $like));
                                        });
                                    });
                            });
                        });
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($gatewayId !== '', fn ($query) => $query->where('gateway_id', $gatewayId))
            ->when($eventType !== '', fn ($query) => $query->where('event_type', $eventType))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'events' => $events,
            'gateways' => PaymentGateway::query()->orderBy('name')->get(['id', 'name', 'code']),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'gateway' => $gatewayId,
                'eventType' => $eventType,
            ],
            'statistics' => [
                'total' => WebhookEvent::query()->count(),
                'pending' => WebhookEvent::query()->where('status', WebhookEventStatus::Pending->value)->count(),
                'processed' => WebhookEvent::query()->where('status', WebhookEventStatus::Processed->value)->count(),
                'failed' => WebhookEvent::query()->where('status', WebhookEventStatus::Failed->value)->count(),
                'ignored' => WebhookEvent::query()->where('status', WebhookEventStatus::Ignored->value)->count(),
                'retried' => WebhookEvent::query()->where('attempts', '>', 1)->count(),
            ],
        ];
    }
}
