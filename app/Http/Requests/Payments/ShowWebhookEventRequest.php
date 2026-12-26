<?php

namespace App\Http\Requests\Payments;

use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ShowWebhookEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('admin');
        $event = $this->route('event');

        return $user instanceof User
            && $event instanceof WebhookEvent
            && Gate::forUser($user)->allows('view', $event);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
