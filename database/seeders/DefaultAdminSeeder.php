<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Users\CreateUserService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class DefaultAdminSeeder extends Seeder
{
    public function run(CreateUserService $service): void
    {
        $name = trim((string) config('auth.default_admin.name'));
        $email = Str::lower(trim((string) config('auth.default_admin.email')));
        $password = (string) config('auth.default_admin.password');

        if ($name === '') {
            throw new RuntimeException('DEFAULT_ADMIN_NAME must not be empty.');
        }

        if ($email === '') {
            throw new RuntimeException('DEFAULT_ADMIN_EMAIL is required to seed the default administrator.');
        }

        if ($password === '') {
            throw new RuntimeException('DEFAULT_ADMIN_PASSWORD is required to seed the default administrator.');
        }

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', 'string', Password::min(8)],
            ],
        );

        if ($validator->fails()) {
            throw new RuntimeException(
                'Invalid default administrator configuration: '.$validator->errors()->first()
            );
        }

        $existing = User::withTrashed()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($existing !== null) {
            if ($existing->trashed()) {
                throw new RuntimeException(
                    "Cannot seed the default administrator: a soft-deleted user already exists with email [{$email}]. Restore or remove it first."
                );
            }

            if (! $existing->role->isAdmin()) {
                throw new RuntimeException(
                    "Cannot seed the default administrator: a non-admin user already exists with email [{$email}]."
                );
            }

            $this->command?->info("Default administrator already exists for [{$email}]; nothing changed.");

            return;
        }

        $service->handle(
            name: $name,
            email: $email,
            password: $password,
            role: UserRole::Admin,
        );

        $this->command?->info("Default administrator created for [{$email}].");
    }
}
