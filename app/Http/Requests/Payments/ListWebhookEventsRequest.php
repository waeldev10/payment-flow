<?php

namespace App\Http\Requests\Payments;

use App\Enums\WebhookEventStatus;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListWebhookEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');

        return $user instanceof User && Gate::forUser($user)->allows('viewAny', WebhookEvent::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', Rule::enum(WebhookEventStatus::class)],
            'gateway' => ['nullable', 'string', 'exists:payment_gateways,id'],
            'event_type' => ['nullable', 'string', 'max:120'],
        ];
    }
}
