<?php

namespace App\Livewire\Dashboard\Payments;

use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Dashboard\Payments\ShowPaymentService;
use App\Services\Payments\CreateRefundService;
use App\Services\Payments\VerifyRefundService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @property-read array{
 *     payment: Payment,
 *     webhookEvents: Collection<int, WebhookEvent>,
 *     refundableAmount: int,
 *     canRefund: bool
 * } $details
 */
class Refunds extends Component
{
    #[Locked]
    public string $paymentId = '';

    public string $amount = '';

    public string $reason = '';

    public string $idempotencyKey = '';

    public function mount(Payment $payment): void
    {
        $this->authorizeForUser($this->admin(), 'view', $payment);

        $this->paymentId = (string) $payment->getKey();
        $this->idempotencyKey = (string) Str::ulid();
    }

    public function submit(CreateRefundService $service): void
    {
        $actor = $this->admin();
        $payment = Payment::query()->findOrFail($this->paymentId);
        $this->authorizeForUser($actor, 'refund', $payment);

        $validated = $this->validate([
            'amount' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999.99'],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotencyKey' => ['required', 'string', 'ulid'],
        ]);

        $reason = trim((string) ($validated['reason'] ?? ''));
        $reason = $reason === '' ? null : $reason;

        try {
            $refund = $service->handle(
                payment: $payment,
                idempotencyKey: (string) $validated['idempotencyKey'],
                amountMinor: $this->amountMinor((string) $validated['amount']),
                reason: $reason,
            );
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            foreach ($errors as $key => $messages) {
                $field = $key === 'idempotency_key' ? 'idempotencyKey' : $key;
                $this->addError($field, (string) ($messages[0] ?? __('payments.refund_failed')));
            }

            $message = (string) (collect($errors)->flatten()->first() ?? __('payments.refund_failed'));

            $this->dispatch(
                'toast',
                type: 'error',
                title: __('payments.toasts.refund_failed_title'),
                message: $message,
            );

            return;
        }

        unset($this->details);

        $this->amount = '';
        $this->reason = '';
        $this->idempotencyKey = (string) Str::ulid();

        if ($refund->status === RefundStatus::Failed) {
            $this->dispatch(
                'toast',
                type: 'error',
                title: __('payments.toasts.refund_failed_title'),
                message: __('payments.refund_failed'),
            );

            return;
        }

        $this->dispatch(
            'toast',
            type: 'success',
            title: __('payments.toasts.refund_requested_title'),
            message: __('payments.refund_requested'),
        );
    }

    public function verifyRefund(string $refundId, VerifyRefundService $service): void
    {
        $refundId = Validator::make(
            ['refundId' => $refundId],
            ['refundId' => ['required', 'ulid']],
        )->validate()['refundId'];

        $actor = $this->admin();
        $refund = Refund::query()
            ->whereKey($refundId)
            ->where('payment_id', $this->paymentId)
            ->firstOrFail();

        $this->authorizeForUser($actor, 'verify', $refund);

        $result = $service->handle($refund, $actor);

        unset($this->details);

        $toast = $this->verificationToast($result['outcome'], $result['changed'], $result['message']);

        $this->dispatch(
            'toast',
            type: $toast['type'],
            title: $toast['title'],
            message: $toast['message'],
        );
    }

    /**
     * @return array{
     *     payment: Payment,
     *     webhookEvents: Collection<int, WebhookEvent>,
     *     refundableAmount: int,
     *     canRefund: bool
     * }
     */
    #[Computed]
    public function details(): array
    {
        $payment = Payment::query()->findOrFail($this->paymentId);

        return app(ShowPaymentService::class)->handle($payment, $this->admin());
    }

    public function render(): View
    {
        return view('livewire.dashboard.payments.refunds');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function amountMinor(string $value): int
    {
        $value = trim($value);
        $parts = explode('.', $value, 2);
        $fraction = str_pad($parts[1] ?? '', 2, '0');

        return ((int) $parts[0] * 100) + (int) substr($fraction, 0, 2);
    }

    /**
     * @return array{type: string, title: string, message: string}
     */
    private function verificationToast(string $outcome, bool $changed, string $message): array
    {
        if ($changed && $outcome === RefundStatus::Succeeded->value) {
            return [
                'type' => 'success',
                'title' => __('payments.toasts.refund_verified_title'),
                'message' => $message,
            ];
        }

        if ($changed && $outcome === RefundStatus::Failed->value) {
            return [
                'type' => 'error',
                'title' => __('payments.toasts.refund_verified_title'),
                'message' => $message,
            ];
        }

        if ($changed && $outcome === RefundStatus::Cancelled->value) {
            return [
                'type' => 'warning',
                'title' => __('payments.toasts.refund_verified_title'),
                'message' => $message,
            ];
        }

        return [
            'type' => 'warning',
            'title' => __('payments.toasts.refund_verification_title'),
            'message' => $message,
        ];
    }
}
