<?php

namespace App\Services\Dashboard\Refunds;

use App\Enums\RefundStatus;
use App\Models\PaymentGateway;
use App\Models\Refund;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ListRefundsService
{
    /**
     * @return array{
     *     refunds: LengthAwarePaginator<int, Refund>,
     *     filters: array{search: string, status: string, gateway: string, dateFrom: string, dateTo: string},
     *     gateways: Collection<int, PaymentGateway>,
     *     statistics: array{total: int, processing: int, succeeded: int, failed: int}
     * }
     */
    public function handle(
        string $status = '',
        string $search = '',
        string $gatewayId = '',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        int $perPage = 20,
        bool $trashed = false,
    ): array {
        $refunds = Refund::query()
            ->when($trashed, fn ($query) => $query->onlyTrashed())
            ->withExists([
                'webhookEvents as has_webhook_events' => fn (Builder $query): Builder => $query->withTrashed(),
            ])
            ->with([
                'payment' => fn ($query) => $query
                    ->withTrashed()
                    ->select(['id', 'order_id', 'payment_number', 'amount', 'currency', 'status', 'deleted_at']),
                'payment.order' => fn ($query) => $query
                    ->withTrashed()
                    ->select(['id', 'user_id', 'order_number', 'customer_email', 'deleted_at']),
                'payment.order.user:id,name,email,deleted_at',
                'paymentAttempt' => fn ($query) => $query
                    ->withTrashed()
                    ->select(['id', 'payment_id', 'gateway_id', 'attempt_number', 'gateway_reference', 'deleted_at']),
                'paymentAttempt.gateway' => fn ($query) => $query
                    ->withTrashed()
                    ->select(['id', 'name', 'code', 'deleted_at']),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';

                $query->where(function ($query) use ($like): void {
                    $query->where('gateway_refund_id', 'like', $like)
                        ->orWhere('reason', 'like', $like)
                        ->orWhereHas('payment', function ($paymentQuery) use ($like): void {
                            $paymentQuery->withTrashed()->where(function ($paymentQuery) use ($like): void {
                                $paymentQuery->where('payment_number', 'like', $like)
                                    ->orWhereHas('order', function ($orderQuery) use ($like): void {
                                        $orderQuery->withTrashed()->where(function ($orderQuery) use ($like): void {
                                            $orderQuery->where('order_number', 'like', $like)
                                                ->orWhere('customer_email', 'like', $like)
                                                ->orWhereHas('user', fn ($userQuery) => $userQuery->withTrashed()->where(function ($userQuery) use ($like): void {
                                                    $userQuery->where('name', 'like', $like)->orWhere('email', 'like', $like);
                                                }));
                                        });
                                    });
                            });
                        });
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($gatewayId !== '', fn ($query) => $query->whereHas('paymentAttempt', function ($attemptQuery) use ($gatewayId): void {
                $attemptQuery->withTrashed()->where('gateway_id', $gatewayId);
            }))
            ->when($dateFrom !== null, fn ($query) => $query->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->whereDate('created_at', '<=', $dateTo))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'refunds' => $refunds,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'gateway' => $gatewayId,
                'dateFrom' => $dateFrom ?? '',
                'dateTo' => $dateTo ?? '',
            ],
            'gateways' => PaymentGateway::withTrashed()->orderBy('name')->get(['id', 'name', 'code']),
            'statistics' => $this->statistics(),
        ];
    }

    /**
     * @return array{total: int, processing: int, succeeded: int, failed: int}
     */
    public function statistics(): array
    {
        $counts = Refund::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(CASE WHEN status IN (?, ?) THEN 1 END) as processing', [
                RefundStatus::Pending->value,
                RefundStatus::Processing->value,
            ])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as succeeded', [RefundStatus::Succeeded->value])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as failed', [RefundStatus::Failed->value])
            ->first()
            ?->getAttributes() ?? [];

        return [
            'total' => (int) ($counts['total'] ?? 0),
            'processing' => (int) ($counts['processing'] ?? 0),
            'succeeded' => (int) ($counts['succeeded'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
        ];
    }
}
