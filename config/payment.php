<?php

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

];
