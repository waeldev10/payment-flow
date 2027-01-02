<?php

namespace App\Services\Dashboard\Payments;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeletePaymentService
{
    public function canDelete(Payment $payment): bool
    {
        if ($payment->trashed()) {
            return false;
        }

        if (in_array($payment->status->value, [PaymentStatus::Pending->value, PaymentStatus::Processing->value], true)) {
            return false;
        }

        return ! $payment->attempts()->withTrashed()
            ->whereIn('status', [PaymentAttemptStatus::Pending->value, PaymentAttemptStatus::Processing->value])
            ->exists();
    }

    public function handle(Payment $payment, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $payment);

        DB::transaction(function () use ($payment): void {
            $target = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canDelete($target)) {
                throw ValidationException::withMessages([
                    'payment' => __('payments.payment_delete_blocked'),
                ]);
            }

            if (! $target->delete()) {
                throw new RuntimeException('Unable to soft delete the payment.');
            }
        });
    }
}
