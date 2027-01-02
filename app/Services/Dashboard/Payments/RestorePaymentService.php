<?php

namespace App\Services\Dashboard\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RestorePaymentService
{
    public function handle(Payment $payment, User $actor): void
    {
        if (! $actor->role->isAdmin()) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($payment): void {
            $target = Payment::onlyTrashed()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $target->restore()) {
                throw new RuntimeException('Unable to restore the payment.');
            }
        });
    }
}
