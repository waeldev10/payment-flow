<?php

namespace App\Services\Dashboard\Payments;

use App\Exceptions\PaymentGatewayConfigurationException;
use App\Models\PaymentGateway;
use App\Services\Payments\GatewayReadinessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TogglePaymentGatewayService
{
    public function __construct(
        private readonly GatewayReadinessService $readiness,
    ) {}

    public function handle(PaymentGateway $gateway, bool $active): string
    {
        if ($active) {
            $capabilities = $this->readiness->for($gateway);

            if (! $capabilities->available) {
                Log::warning('Gateway activation blocked by configuration.', [
                    'gateway_code' => $gateway->code,
                    'reason_codes' => $capabilities->configurationIssues,
                ]);

                throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
            }
        }

        DB::transaction(function () use ($gateway, $active): PaymentGateway {
            $lockedGateway = PaymentGateway::query()->whereKey($gateway->getKey())->lockForUpdate()->firstOrFail();
            $lockedGateway->update(['is_active' => $active]);

            return $lockedGateway->refresh();
        });

        return $active ? __('payments.gateway_enabled') : __('payments.gateway_disabled');
    }
}
