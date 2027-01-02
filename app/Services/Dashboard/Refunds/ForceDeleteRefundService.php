<?php

namespace App\Services\Dashboard\Refunds;

use App\Enums\RefundStatus;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ForceDeleteRefundService
{
    public function canForceDelete(Refund $refund): bool
    {
        if (! $refund->trashed() || ! in_array($refund->status, [RefundStatus::Failed, RefundStatus::Cancelled], true)) {
            return false;
        }

        return ! $refund->webhookEvents()->withTrashed()->exists();
    }

    public function handle(Refund $refund, User $actor): void
    {
        if (! $actor->role->isAdmin()) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($refund): void {
            $target = Refund::onlyTrashed()
                ->whereKey($refund->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($target->status === RefundStatus::Succeeded) {
                throw ValidationException::withMessages([
                    'refund' => __('payments.refund_force_delete_succeeded'),
                ]);
            }

            if ($target->webhookEvents()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'refund' => __('payments.refund_force_delete_has_history'),
                ]);
            }

            if (! in_array($target->status, [RefundStatus::Failed, RefundStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'refund' => __('payments.refund_force_delete_not_allowed'),
                ]);
            }

            try {
                if (! $target->forceDelete()) {
                    throw new RuntimeException('Unable to permanently delete the refund.');
                }
            } catch (QueryException) {
                throw ValidationException::withMessages([
                    'refund' => __('payments.refund_force_delete_blocked'),
                ]);
            }
        });
    }
}
