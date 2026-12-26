<?php

namespace App\Http\Requests\Payments;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class InitiateStorefrontPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web') instanceof User;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }

    public function customer(): User
    {
        return $this->user('web');
    }
}
