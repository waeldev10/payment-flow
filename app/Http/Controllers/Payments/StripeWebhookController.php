<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\ReceiveStripeWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, ReceiveStripeWebhookService $service): JsonResponse
    {
        $service->handle($request->getContent(), (string) $request->header('Stripe-Signature', ''));

        return response()->json(['received' => true]);
    }
}
