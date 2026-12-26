<?php

namespace App\Services\Payments;

use App\Data\Payments\GatewayCapabilities;
use App\Models\PaymentGateway as PaymentGatewayRecord;

class GatewayReadinessService
{
    public function __construct(
        private readonly PaymentGatewayRegistry $registry,
    ) {}

    public function for(PaymentGatewayRecord $gateway): GatewayCapabilities
    {
        $adapter = $this->registry->forCode($gateway->code);

        if ($adapter === null) {
            return new GatewayCapabilities(
                available: false,
                paymentMethods: [],
                currencies: $gateway->supported_currencies ?? [],
                configurationIssues: ['adapter_missing'],
            );
        }

        $capabilities = $adapter->capabilities();
        $issues = $capabilities->configurationIssues;
        $gatewayCurrencies = $gateway->supported_currencies ?? [];
        $adapterCurrencies = $capabilities->currencies;

        if ($gatewayCurrencies === []) {
            $issues[] = 'currency_settings_missing';
        } elseif ($adapterCurrencies !== [] && array_intersect($gatewayCurrencies, $adapterCurrencies) === []) {
            $issues[] = 'currency_settings_mismatch';
        }

        $issues = array_values(array_unique($issues));

        return new GatewayCapabilities(
            available: $capabilities->available && $issues === [],
            paymentMethods: $capabilities->paymentMethods,
            currencies: $capabilities->currencies,
            configurationIssues: $issues,
        );
    }
}
