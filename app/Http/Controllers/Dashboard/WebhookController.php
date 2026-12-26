<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\ListWebhookEventsRequest;
use App\Http\Requests\Payments\ShowWebhookEventRequest;
use App\Models\WebhookEvent;
use App\Services\Dashboard\Payments\ShowWebhookEventService;
use Illuminate\Contracts\View\View;

class WebhookController extends Controller
{
    public function index(ListWebhookEventsRequest $request): View
    {
        return view('dashboard.gateways.webhooks');
    }

    public function show(ShowWebhookEventRequest $request, WebhookEvent $event, ShowWebhookEventService $service): View
    {
        return view('dashboard.gateways.webhook-show', $service->handle($event));
    }
}
