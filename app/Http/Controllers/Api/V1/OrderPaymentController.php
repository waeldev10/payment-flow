<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\PaymentGatewayConfigurationException;
use App\Exceptions\PaymentInitiationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Resources\Api\PaymentResource;
use App\Models\Order;
use App\Services\Payments\InitiatePaymentService;
use App\Services\Payments\ShowOrderPaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;

class OrderPaymentController extends Controller
{
    public function store(StorePaymentRequest $request, Order $order, InitiatePaymentService $service): JsonResponse|PaymentResource
    {
        try {
            $attempt = $service->handle((string) $order->getKey(), $request->customer());
        } catch (AuthorizationException) {
            return response()->json(['message' => __('غير مصرح بهذا الإجراء.')], 403);
        } catch (PaymentInitiationException|PaymentGatewayConfigurationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return PaymentResource::fromAttempt($attempt)->response()->setStatusCode(202);
    }

    public function show(StorePaymentRequest $request, Order $order, ShowOrderPaymentService $service): PaymentResource
    {
        $payment = $service->handle($order, $request->customer());

        return PaymentResource::make($payment);
    }
}
