<?php

namespace App\Services\Dashboard\Payments;

use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ForceDeletePaymentGatewayService
{
    public function handle(PaymentGateway $gateway, User $actor): void
    {
        Gate::forUser($actor)->authorize('forceDelete', $gateway);

        DB::transaction(function () use ($gateway): void {
            $target = PaymentGateway::onlyTrashed()
                ->whereKey($gateway->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! app(DeletePaymentGatewayService::class)->canDelete($target)) {
                throw ValidationException::withMessages([
                    'gateway' => __('payments.gateway_force_delete_has_history'),
                ]);
            }

            try {
                if (! $target->forceDelete()) {
                    throw new RuntimeException('Unable to permanently delete the payment gateway.');
                }
            } catch (QueryException) {
                throw ValidationException::withMessages([
                    'gateway' => __('payments.gateway_force_delete_blocked'),
                ]);
            }
        });
    }
}
