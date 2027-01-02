<?php

namespace App\Models;

use App\Enums\WebhookEventStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'gateway_id',
    'event_id',
    'event_type',
    'payment_attempt_id',
    'refund_id',
    'payload',
    'status',
    'attempts',
    'processed_at',
    'last_error',
])]
#[Hidden(['payload'])]
class WebhookEvent extends Model
{
    use HasUlids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => WebhookEventStatus::class,
            'attempts' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function eventTypeLabels(): array
    {
        return [
            'checkout.session.completed' => 'اكتملت جلسة الدفع',
            'checkout.session.async_payment_succeeded' => 'نجح الدفع بعد المعالجة',
            'checkout.session.async_payment_failed' => 'فشل الدفع بعد المعالجة',
            'checkout.session.expired' => 'انتهت صلاحية جلسة الدفع',
            'payment_intent.succeeded' => 'إشعار معلوماتي: نجحت نية الدفع (لا يغيّر حالة الطلب)',
            'payment_intent.payment_failed' => 'إشعار معلوماتي: فشلت نية الدفع (لا يغيّر حالة الطلب)',
            'refund.created' => 'تم إنشاء استرداد',
            'refund.updated' => 'تم تحديث الاسترداد',
            'refund.failed' => 'فشل الاسترداد',
            'charge.refund.updated' => 'تم تحديث استرداد الدفعة',
        ];
    }

    public static function eventTypeLabel(?string $eventType): string
    {
        if (! is_string($eventType) || trim($eventType) === '') {
            return 'نوع حدث آخر';
        }

        return self::eventTypeLabels()[$eventType] ?? 'نوع حدث آخر';
    }

    /**
     * Get the gateway that delivered the event.
     *
     * @return BelongsTo<PaymentGateway, $this>
     */
    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'gateway_id');
    }

    /**
     * Get the payment attempt associated with the event.
     *
     * @return BelongsTo<PaymentAttempt, $this>
     */
    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }

    /**
     * Get the refund associated with the event.
     *
     * @return BelongsTo<Refund, $this>
     */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }
}
