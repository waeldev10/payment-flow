<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class InvalidWebhookRequestException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => __('payments.invalid_webhook')], 400);
    }
}
