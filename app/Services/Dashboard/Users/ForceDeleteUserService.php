<?php

namespace App\Services\Dashboard\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ForceDeleteUserService
{
    public function handle(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor): void {
            $target = User::onlyTrashed()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($target->is($actor)) {
                throw ValidationException::withMessages([
                    'user' => 'لا يمكنك حذف حسابك الحالي نهائيا.',
                ]);
            }

            if ($target->role->isAdmin()) {
                $otherAdmins = User::query()
                    ->where('role', UserRole::Admin->value)
                    ->whereKeyNot($target->getKey())
                    ->lockForUpdate()
                    ->count();

                if ($otherAdmins === 0) {
                    throw ValidationException::withMessages([
                        'user' => 'لا يمكن حذف آخر مدير نشط في النظام نهائيا.',
                    ]);
                }
            }

            if ($target->orders()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'user' => 'لا يمكن حذف هذا المستخدم نهائيا لوجود طلبات مرتبطة به. يمكنك استعادته أو الاحتفاظ بسجله.',
                ]);
            }

            if ($target->createdProducts()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'user' => 'لا يمكن حذف هذا المستخدم نهائيا لوجود منتجات مرتبطة به. يمكنك استعادته أو الاحتفاظ بسجله.',
                ]);
            }

            $target->notifications()->withTrashed()->forceDelete();
            $target->tokens()->delete();

            try {
                $target->forceDelete();
            } catch (QueryException) {
                throw ValidationException::withMessages([
                    'user' => 'لا يمكن حذف هذا المستخدم نهائيا لوجود سجلات مرتبطة به في النظام.',
                ]);
            }
        });
    }
}
