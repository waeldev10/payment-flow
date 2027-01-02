<?php

namespace App\Services\Dashboard\Refunds;

use App\Enums\RefundStatus;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteRefundService
{
    public function canDelete(Refund $refund): bool
    {
        if ($refund->trashed()) {
            return false;
        }

        return ! in_array($refund->status, [RefundStatus::Pending, RefundStatus::Processing], true);
    }

    public function handle(Refund $refund, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $refund);

        DB::transaction(function () use ($refund): void {
            $target = Refund::query()
                ->whereKey($refund->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canDelete($target)) {
                throw ValidationException::withMessages([
                    'refund' => __('payments.refund_delete_blocked'),
                ]);
            }

            if (! $target->delete()) {
                throw new RuntimeException('Unable to soft delete the refund.');
            }
        });
    }
}
