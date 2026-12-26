<?php

namespace App\Http\Requests\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ShowPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');
        $payment = $this->route('payment');

        return $user instanceof User
            && $payment instanceof Payment
            && Gate::forUser($user)->allows('view', $payment);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }

    public function admin(): User
    {
        /** @var User $user */
        $user = $this->user('admin');

        return $user;
    }
}
