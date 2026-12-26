<?php

namespace App\Services\Dashboard\Payments;

use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class RestorePaymentGatewayService
{
    public function handle(PaymentGateway $gateway, User $actor): void
    {
        Gate::forUser($actor)->authorize('restore', $gateway);

        DB::transaction(function () use ($gateway): void {
            $target = PaymentGateway::onlyTrashed()
                ->whereKey($gateway->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $target->restore()) {
                throw new RuntimeException('Unable to restore the payment gateway.');
            }

            $target->update(['is_active' => false]);
        });
    }
}
