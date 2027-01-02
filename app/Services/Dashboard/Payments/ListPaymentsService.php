<?php

namespace App\Services\Dashboard\Payments;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentGateway;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ListPaymentsService
{
    /**
     * @return array{
     *     payments: LengthAwarePaginator<int, Payment>,
     *     status: string,
     *     filters: array{search: string, status: string, gateway: string, dateFrom: string, dateTo: string},
     *     gateways: Collection<int, PaymentGateway>,
     *     statistics: array{total: int, processing: int, succeeded: int, failed: int}
     * }
     */
    public function handle(
        string $status = '',
        int $perPage = 20,
        string $search = '',
        string $gatewayId = '',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        bool $trashed = false,
    ): array {
        $payments = Payment::query()
            ->when($trashed, fn ($query) => $query->onlyTrashed())
            ->with([
                'order' => fn ($query) => $query->withTrashed()->select(['id', 'user_id', 'order_number', 'customer_email', 'deleted_at']),
                'order.user:id,name,email,deleted_at',
                'latestAttempt.gateway' => fn ($query) => $query->withTrashed()->select(['id', 'name', 'code']),
            ])
            ->withCount([
                'attempts' => fn ($query) => $query->withTrashed(),
                'refunds' => fn ($query) => $query->withTrashed(),
            ])
            ->withExists([
                'attempts as has_active_attempts' => fn (Builder $query): Builder => $query
                    ->withTrashed()
                    ->whereIn('status', [PaymentAttemptStatus::Pending->value, PaymentAttemptStatus::Processing->value]),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';

                $query->where(function ($query) use ($like): void {
                    $query->where('payment_number', 'like', $like)
                        ->orWhereHas('order', function ($orderQuery) use ($like): void {
                            $orderQuery->withTrashed()->where(function ($orderQuery) use ($like): void {
                                $orderQuery->where('order_number', 'like', $like)
                                    ->orWhere('customer_email', 'like', $like)
                                    ->orWhereHas('user', fn ($userQuery) => $userQuery->withTrashed()->where(function ($userQuery) use ($like): void {
                                        $userQuery->where('name', 'like', $like)->orWhere('email', 'like', $like);
                                    }));
                            });
                        })
                        ->orWhereHas('attempts', function ($attemptQuery) use ($like): void {
                            $attemptQuery->withTrashed()->where('gateway_reference', 'like', $like);
                        });
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($gatewayId !== '', fn ($query) => $query->whereHas('attempts', function ($attemptQuery) use ($gatewayId): void {
                $attemptQuery->withTrashed()->where('gateway_id', $gatewayId);
            }))
            ->when($dateFrom !== null, fn ($query) => $query->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->whereDate('created_at', '<=', $dateTo))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'payments' => $payments,
            'status' => $status,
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
        $counts = Payment::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as processing', [PaymentStatus::Processing->value])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as succeeded', [PaymentStatus::Succeeded->value])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as failed', [PaymentStatus::Failed->value])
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
