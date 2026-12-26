<?php

namespace App\Http\Requests\Payments;

use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class TogglePaymentGatewayRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');
        $gateway = $this->route('gateway');

        return $user instanceof User
            && $gateway instanceof PaymentGateway
            && Gate::forUser($user)->allows('update', $gateway);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
