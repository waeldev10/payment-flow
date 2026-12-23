<?php

namespace App\Http\Requests\Dashboard\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\CurrentPassword;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::guard('web')->check() || Auth::guard('admin')->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->rulesForGuard('web');
    }

    /**
     * Get the validation rules for the given authentication guard.
     *
     * @return array<string, mixed>
     */
    public function rulesForGuard(string $guard): array
    {
        return [
            'current_password' => ['required', 'string', (new CurrentPassword)->guard($guard)],
            'password' => ['required', 'string', 'confirmed', Password::default()],
        ];
    }
}
