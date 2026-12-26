<?php

namespace App\Data\Payments;

use App\Models\PaymentGateway;

final readonly class GatewayAdminSummary
{
    /**
     * @param  list<string>  $paymentMethods
     * @param  list<string>  $currencies
     * @param  list<string>  $configurationIssues
     */
    public function __construct(
        public PaymentGateway $gateway,
        public bool $adapterAvailable,
        public bool $configurationReady,
        public array $paymentMethods,
        public array $currencies,
        public array $configurationIssues,
        public bool $canDelete = false,
    ) {}
}
