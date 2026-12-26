<?php

namespace App\Http\Requests\Payments;

use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ListPaymentGatewaysRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');

        return $user instanceof User && Gate::forUser($user)->allows('viewAny', PaymentGateway::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
