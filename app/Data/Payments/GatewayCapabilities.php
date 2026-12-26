<?php

namespace App\Data\Payments;

final readonly class GatewayCapabilities
{
    /**
     * @param  list<string>  $paymentMethods
     * @param  list<string>  $currencies
     * @param  list<string>  $configurationIssues
     */
    public function __construct(
        public bool $available,
        public array $paymentMethods,
        public array $currencies,
        public array $configurationIssues = [],
    ) {}
}
