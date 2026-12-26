<?php

use App\Gateways\Stripe\StripeGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Currencies
    |--------------------------------------------------------------------------
    |
    | Payment Flow stores monetary amounts as unsigned big integers in the
    | currency's minor unit. Only these centrally configured currencies may
    | be selected by application code; provider adapters handle provider-
    | specific amount conversion.
    |
    */

    'default_currency' => 'USD',

    'supported_currencies' => [
        'USD',
        'SAR',
        'YER',
    ],

    /*
    |--------------------------------------------------------------------------
    | Gateway Adapters
    |--------------------------------------------------------------------------
    |
    | Only providers with an implemented adapter can be configured, resolved,
    | activated, or used for new payment attempts. Adding another gateway
    | requires a new adapter class and an entry in this map.
    |
    */

    'default_gateway' => 'stripe',

    'gateway_adapters' => [
        'stripe' => StripeGateway::class,
    ],

];
