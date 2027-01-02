<?php

namespace App\Services\Dashboard\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ForceDeletePaymentService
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

            if ($target->attempts()->withTrashed()->exists() || $target->refunds()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'payment' => __('payments.payment_force_delete_has_history'),
                ]);
            }

            try {
                if (! $target->forceDelete()) {
                    throw new RuntimeException('Unable to permanently delete the payment.');
                }
            } catch (QueryException) {
                throw ValidationException::withMessages([
                    'payment' => __('payments.payment_force_delete_blocked'),
                ]);
            }
        });
    }
}
