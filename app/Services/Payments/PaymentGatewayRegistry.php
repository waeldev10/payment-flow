<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Exceptions\PaymentGatewayConfigurationException;
use Illuminate\Contracts\Container\Container;

class PaymentGatewayRegistry
{
    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        $adapters = config('payment.gateway_adapters', []);

        if (! is_array($adapters)) {
            return [];
        }

        return array_values(array_filter(
            array_keys($adapters),
            fn (mixed $code): bool => is_string($code) && $code !== '',
        ));
    }

    public function forCode(string $code): ?PaymentGateway
    {
        $adapters = config('payment.gateway_adapters', []);

        if (! is_array($adapters)) {
            return null;
        }

        $adapterClass = $adapters[$code] ?? null;

        if (! is_string($adapterClass) || ! is_subclass_of($adapterClass, PaymentGateway::class)) {
            return null;
        }

        $adapter = $this->container->make($adapterClass);

        if (! $adapter instanceof PaymentGateway || $adapter->gatewayCode() !== $code) {
            return null;
        }

        return $adapter;
    }

    public function default(): PaymentGateway
    {
        $code = config('payment.default_gateway', 'stripe');

        if (! is_string($code) || $code === '') {
            throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
        }

        $adapter = $this->forCode($code);

        if ($adapter === null) {
            throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
        }

        return $adapter;
    }
}
