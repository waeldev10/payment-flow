<?php

namespace App\Notifications;

use App\Enums\RefundStatus;

class RefundStatusChangedNotification extends ApplicationNotification
{
    public function __construct(
        public string $orderNumber,
        public string $status,
        public bool $admin = false,
        public ?string $refundId = null,
        public ?string $paymentNumber = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $labels = [
            RefundStatus::Pending->value => [
                'title' => 'طلب استرداد قيد الانتظار',
                'message' => "تم تسجيل طلب استرداد للطلب {$this->orderNumber} وهو قيد الانتظار.",
                'icon' => 'clock',
                'tone' => 'warning',
            ],
            RefundStatus::Processing->value => [
                'title' => 'جار معالجة الاسترداد',
                'message' => "تجري حاليا معالجة استرداد مبلغ الطلب {$this->orderNumber}.",
                'icon' => 'rotate-ccw',
                'tone' => 'info',
            ],
            RefundStatus::Succeeded->value => [
                'title' => 'تمت معالجة الاسترداد',
                'message' => "تم استرداد مبلغ الطلب {$this->orderNumber} بنجاح.",
                'icon' => 'check-circle',
                'tone' => 'success',
            ],
            RefundStatus::Failed->value => [
                'title' => 'تعذر تنفيذ الاسترداد',
                'message' => "تعذر تنفيذ الاسترداد للطلب {$this->orderNumber}. يرجى المراجعة.",
                'icon' => 'alert-circle',
                'tone' => 'danger',
            ],
            RefundStatus::Cancelled->value => [
                'title' => 'تم إلغاء الاسترداد',
                'message' => "تم إلغاء طلب الاسترداد للطلب {$this->orderNumber}.",
                'icon' => 'x-circle',
                'tone' => 'neutral',
            ],
        ];

        $data = $labels[$this->status] ?? [
            'title' => 'تحديث الاسترداد',
            'message' => "تم تحديث حالة الاسترداد للطلب {$this->orderNumber}.",
            'icon' => 'rotate-ccw',
            'tone' => 'info',
        ];

        $payload = array_merge($data, [
            'route' => $this->admin ? 'dashboard.refunds.index' : 'profile.show',
            'status' => $this->status,
        ]);

        if ($this->refundId !== null) {
            $payload['refund_id'] = $this->refundId;
        }

        if ($this->paymentNumber !== null) {
            $payload['payment_number'] = $this->paymentNumber;
        }

        return $this->payload($payload);
    }
}
