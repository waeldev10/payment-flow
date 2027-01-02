<?php

namespace App\Http\Requests\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');
        $payment = $this->route('payment');

        return $user instanceof User
            && $payment instanceof Payment
            && Gate::forUser($user)->allows('refund', $payment);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999.99'],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'ulid'],
        ];
    }

    public function amountMinor(): int
    {
        $value = trim((string) $this->validated('amount'));
        $parts = explode('.', $value, 2);
        $fraction = str_pad($parts[1] ?? '', 2, '0');

        return ((int) $parts[0] * 100) + (int) substr($fraction, 0, 2);
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        if (! is_string($reason)) {
            return null;
        }

        $reason = trim($reason);

        return $reason === '' ? null : $reason;
    }

    public function idempotencyKey(): string
    {
        return (string) $this->validated('idempotency_key');
    }
}
