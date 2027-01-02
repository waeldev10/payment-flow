<?php

namespace App\Services\Dashboard\Refunds;

use App\Models\Refund;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RestoreRefundService
{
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

            if (! $target->restore()) {
                throw new RuntimeException('Unable to restore the refund.');
            }
        });
    }
}
