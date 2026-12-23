<?php

namespace App\Services\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use App\Notifications\ProductActivityNotification;
use Illuminate\Support\Facades\DB;

class NotifyProductActivity
{
    public function dispatch(Product $product, User $actor, string $operation, string $eventId): void
    {
        $productId = (string) $product->getKey();
        $productName = $product->name;
        $actorId = (string) $actor->getKey();
        $actorName = $actor->name;

        DB::afterCommit(function () use ($productId, $productName, $actorId, $actorName, $operation, $eventId, $actor): void {
            $notification = new ProductActivityNotification(
                productId: $productId,
                productName: $productName,
                operation: $operation,
                eventId: $eventId,
                actorId: $actorId,
                actorName: $actorName,
            );

            $alreadyNotified = $actor->notifications()
                ->withTrashed()
                ->where('type', ProductActivityNotification::class)
                ->where('data->event_id', $eventId)
                ->exists();

            if (! $alreadyNotified) {
                $actor->notifyNow($notification);
            }
        });
    }
}
