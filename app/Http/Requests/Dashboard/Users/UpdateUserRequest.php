<?php

namespace App\Http\Requests\Dashboard\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = Auth::guard('admin')->user();
        $target = $this->route('user');

        if (! $user instanceof User) {
            return false;
        }

        if ($target instanceof User) {
            return $user->can('update', $target);
        }

        return $user->role->isAdmin();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $admin = Auth::guard('admin')->user();
        $target = $this->route('user');
        $isSelf = $admin instanceof User && $target instanceof User && $admin->is($target);

        return $this->rulesFor(
            $target instanceof User ? (string) $target->getKey() : null,
            ! $isSelf,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rulesFor(?string $ignoreUserId = null, bool $allowRoleChange = true): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($ignoreUserId),
            ],
        ];

        if ($allowRoleChange) {
            $rules['role'] = ['required', Rule::in(UserRole::values())];
        }

        return $rules;
    }
}
