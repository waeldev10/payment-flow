<?php

namespace App\Services\Auth;

class CustomerLoginThrottle extends LoginThrottle
{
    protected function emailLimiter(): string
    {
        return 'customer-login';
    }

    protected function ipLimiter(): string
    {
        return 'customer-login-ip';
    }
}
