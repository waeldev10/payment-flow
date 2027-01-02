<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\ListRefundsRequest;
use App\Http\Requests\Payments\StoreRefundRequest;
use App\Models\Payment;
use App\Services\Payments\CreateRefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RefundController extends Controller
{
    public function index(ListRefundsRequest $request): View
    {
        return view('dashboard.refunds.index');
    }

    public function store(StoreRefundRequest $request, Payment $payment, CreateRefundService $service): RedirectResponse
    {
        try {
            $refund = $service->handle(
                payment: $payment,
                idempotencyKey: $request->idempotencyKey(),
                amountMinor: $request->amountMinor(),
                reason: $request->reason(),
            );
        } catch (ValidationException $exception) {
            return back()
                ->withInput()
                ->withErrors($exception->errors())
                ->with('toast', [
                    'type' => 'error',
                    'title' => __('payments.toasts.refund_failed_title'),
                    'message' => collect($exception->errors())->flatten()->first() ?? __('payments.refund_failed'),
                ]);
        }

        if ($refund->status === RefundStatus::Failed) {
            return redirect()
                ->route('dashboard.payments.show', $payment)
                ->with('toast', [
                    'type' => 'error',
                    'title' => __('payments.toasts.refund_failed_title'),
                    'message' => __('payments.refund_failed'),
                ]);
        }

        return redirect()
            ->route('dashboard.payments.show', $payment)
            ->with('toast', [
                'type' => 'success',
                'title' => __('payments.toasts.refund_requested_title'),
                'message' => __('payments.refund_requested'),
            ]);
    }
}
