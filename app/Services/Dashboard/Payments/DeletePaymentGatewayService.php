<?php

namespace App\Services\Dashboard\Payments;

use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeletePaymentGatewayService
{
    public function canDelete(PaymentGateway $gateway): bool
    {
        return ! $gateway->attempts()->withTrashed()->exists()
            && ! $gateway->webhookEvents()->withTrashed()->exists();
    }

    public function handle(PaymentGateway $gateway, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $gateway);

        DB::transaction(function () use ($gateway): void {
            $target = PaymentGateway::query()
                ->whereKey($gateway->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canDelete($target)) {
                throw ValidationException::withMessages([
                    'gateway' => __('payments.gateway_delete_has_history'),
                ]);
            }

            $target->update(['is_active' => false]);

            if (! $target->delete()) {
                throw new RuntimeException('Unable to soft delete the payment gateway.');
            }
        });
    }
}
