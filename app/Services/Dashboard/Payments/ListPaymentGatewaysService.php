<?php

namespace App\Services\Dashboard\Payments;

use App\Data\Payments\GatewayAdminSummary;
use App\Models\PaymentGateway;
use App\Services\Payments\GatewayReadinessService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListPaymentGatewaysService
{
    public function __construct(
        private readonly GatewayReadinessService $readiness,
    ) {}

    /**
     * @return array{
     *     gateways: LengthAwarePaginator<int, GatewayAdminSummary>,
     *     statistics: array{total: int, active: int, ready: int, attempts: int}
     * }
     */
    public function handle(int $perPage = 12): array
    {
        $gateways = PaymentGateway::query()
            ->withCount([
                'attempts' => fn ($query) => $query->withTrashed(),
                'webhookEvents' => fn ($query) => $query->withTrashed(),
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->through(function (PaymentGateway $gateway): GatewayAdminSummary {
                $capabilities = $this->readiness->for($gateway);

                return new GatewayAdminSummary(
                    gateway: $gateway,
                    adapterAvailable: ! in_array('adapter_missing', $capabilities->configurationIssues, true),
                    configurationReady: $capabilities->available,
                    paymentMethods: $capabilities->paymentMethods,
                    currencies: $capabilities->currencies,
                    configurationIssues: $capabilities->configurationIssues,
                    canDelete: (int) $gateway->attempts_count === 0
                        && (int) $gateway->webhook_events_count === 0,
                );
            });

        return [
            'gateways' => $gateways,
            'statistics' => [
                'total' => PaymentGateway::query()->count(),
                'active' => PaymentGateway::query()->where('is_active', true)->count(),
                'ready' => PaymentGateway::query()->get()->filter(fn (PaymentGateway $gateway): bool => $this->readiness->for($gateway)->available)->count(),
                'attempts' => PaymentGateway::query()->withCount('attempts')->get()->sum('attempts_count'),
            ],
        ];
    }
}
