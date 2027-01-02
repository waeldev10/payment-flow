<?php

namespace App\Http\Requests\Storefront;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web') !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'submission_key' => ['required', 'ulid'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        session()->flash('toast', [
            'type' => 'error',
            'title' => __('orders.create_failed_title'),
            'message' => (string) ($validator->errors()->first() ?: __('orders.product_unavailable')),
        ]);

        parent::failedValidation($validator);
    }
}
