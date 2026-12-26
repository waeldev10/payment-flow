<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class WebhookProcessingFailedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Webhook processing failed.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => __('payments.webhook_temporarily_unavailable')], 500);
    }
}
