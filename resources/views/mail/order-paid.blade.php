<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('orders.paid_email.subject', ['order' => $orderNumber]) }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f6f8; font-family: Tahoma, Arial, sans-serif; color: #1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="rtl" style="background-color: #f4f6f8; padding: 24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="rtl" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e5e7eb;">
                    <tr>
                        <td style="background-color: #0f766e; padding: 24px; text-align: right;">
                            <p style="margin: 0; font-size: 20px; font-weight: bold; color: #ffffff;">{{ __('orders.paid_email.subject', ['order' => $orderNumber]) }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 28px 24px; text-align: right; font-size: 15px; line-height: 1.9;">
                            <p style="margin: 0 0 16px; font-weight: bold;">{{ $customerName !== null ? __('orders.paid_email.greeting', ['name' => $customerName]) : __('orders.paid_email.greeting_fallback') }}</p>
                            <p style="margin: 0 0 20px;">{{ __('orders.paid_email.intro', ['order' => $orderNumber]) }}</p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="rtl" style="border: 1px solid #e5e7eb; border-radius: 8px; background-color: #f9fafb;">
                                <tr>
                                    <td style="padding: 12px 16px; font-size: 13px; color: #6b7280; border-bottom: 1px solid #e5e7eb;">{{ __('orders.paid_email.order_reference') }}</td>
                                    <td style="padding: 12px 16px; font-size: 14px; font-weight: bold; text-align: left; border-bottom: 1px solid #e5e7eb;" dir="ltr">{{ $orderNumber }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 12px 16px; font-size: 13px; color: #6b7280; @if ($paymentNumber !== null) border-bottom: 1px solid #e5e7eb; @endif">{{ __('orders.paid_email.order_total') }}</td>
                                    <td style="padding: 12px 16px; font-size: 14px; font-weight: bold; text-align: left; @if ($paymentNumber !== null) border-bottom: 1px solid #e5e7eb; @endif" dir="ltr">{{ $formattedTotal }}</td>
                                </tr>
                                @if ($paymentNumber !== null)
                                    <tr>
                                        <td style="padding: 12px 16px; font-size: 13px; color: #6b7280;">{{ __('orders.paid_email.payment_reference') }}</td>
                                        <td style="padding: 12px 16px; font-size: 14px; font-weight: bold; text-align: left;" dir="ltr">{{ $paymentNumber }}</td>
                                    </tr>
                                @endif
                            </table>

                            <p style="margin: 20px 0 0;">{{ __('orders.paid_email.next_step') }}</p>
                            <p style="margin: 16px 0 0; color: #6b7280;">{{ __('orders.paid_email.footer') }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
