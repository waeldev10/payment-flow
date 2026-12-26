<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class WebhookConfigurationUnavailableException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => __('payments.webhook_temporarily_unavailable')], 503);
    }
}
