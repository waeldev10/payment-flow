<?php

namespace App\Services\Dashboard\Payments;

use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UpdatePaymentGatewayService
{
    /**
     * @param  array{name: string, supported_currencies: list<string>}  $data
     */
    public function handle(PaymentGateway $gateway, User $actor, array $data): PaymentGateway
    {
        if (! $actor->role->isAdmin()) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($gateway, $data): PaymentGateway {
            $target = PaymentGateway::query()
                ->whereKey($gateway->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($target->trashed()) {
                throw (new ModelNotFoundException)->setModel(PaymentGateway::class, [$target->getKey()]);
            }

            $target->fill([
                'name' => trim($data['name']),
                'supported_currencies' => array_values(array_unique($data['supported_currencies'])),
            ]);

            if (! $target->save()) {
                throw new RuntimeException('Unable to save the payment gateway.');
            }

            return $target->refresh();
        });
    }
}
