<?php

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

test('database notifications use ulids and polymorphic user relationships', function () {
    $user = User::factory()->create();

    $notification = new class extends Notification
    {
        /**
         * @return array<int, string>
         */
        public function via(object $notifiable): array
        {
            return ['database'];
        }

        /**
         * @return array<string, string>
         */
        public function toArray(object $notifiable): array
        {
            return ['message' => 'Payment succeeded.'];
        }
    };

    $user->notify($notification);

    $stored = $user->notifications()->sole();

    expect(Schema::hasColumn('notifications', 'deleted_at'))->toBeTrue()
        ->and(Str::isUlid($stored->id))->toBeTrue()
        ->and($stored->id)->toHaveLength(26)
        ->and($stored->type)->toBe($notification::class)
        ->and($stored->notifiable_type)->toBe($user->getMorphClass())
        ->and($stored->notifiable_id)->toBe($user->id)
        ->and($stored->data)->toBe(['message' => 'Payment succeeded.'])
        ->and($stored->read_at)->toBeNull()
        ->and($stored->notifiable->is($user))->toBeTrue();

    $stored->delete();

    expect($user->notifications()->count())->toBe(0)
        ->and($user->notifications()->withTrashed()->count())->toBe(1)
        ->and($user->notifications()->onlyTrashed()->sole()->id)->toBe($stored->id);
});
