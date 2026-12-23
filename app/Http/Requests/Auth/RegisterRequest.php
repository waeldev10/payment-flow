<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Users\CreateUserService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::default()],
        ];
    }

    /**
     * Register the validated customer account without trusting any role input.
     */
    public function register(CreateUserService $service): User
    {
        return $service->handle(
            name: $this->validated('name'),
            email: Str::lower(trim((string) $this->validated('email'))),
            password: $this->validated('password'),
            role: UserRole::Customer,
        );
    }
}
