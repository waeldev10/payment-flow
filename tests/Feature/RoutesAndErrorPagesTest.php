<?php

use App\Http\Controllers\Dashboard\GatewayController;
use App\Http\Controllers\Dashboard\OrderController;
use App\Http\Controllers\Dashboard\PaymentController;
use App\Http\Controllers\Dashboard\RefundController;
use App\Http\Controllers\Dashboard\WebhookController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

it('maps unfinished dashboard sections to their dedicated controllers without changing routes', function () {
    $expectedRoutes = [
        'dashboard.orders.index' => ['dashboard/orders', OrderController::class.'@index'],
        'dashboard.payments.index' => ['dashboard/payments', PaymentController::class.'@index'],
        'dashboard.refunds.index' => ['dashboard/refunds', RefundController::class.'@index'],
        'dashboard.gateways.index' => ['dashboard/gateways', GatewayController::class.'@index'],
        'dashboard.gateways.webhooks' => ['dashboard/gateways/webhooks', WebhookController::class.'@index'],
    ];

    foreach ($expectedRoutes as $name => [$uri, $action]) {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull()
            ->and($route->uri())->toBe($uri)
            ->and($route->getActionName())->toBe($action)
            ->and($route->middleware())->toContain('admin');
    }
});

it('adds Livewire navigation to storefront and dashboard navigation links', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('wire:navigate', false);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.notifications.index'))
        ->assertOk()
        ->assertSee('href="'.route('dashboard.notifications.index').'"', false)
        ->assertSee('wire:navigate', false);
});

it('renders safe Arabic RTL error pages while preserving each HTTP status', function () {
    config(['app.debug' => false]);

    Route::get('/test-errors/{status}', function (int $status) {
        abort($status);
    });

    $titles = [
        401 => 'يتطلب تسجيل الدخول',
        403 => 'غير مصرح',
        404 => 'الصفحة غير موجودة',
        419 => 'انتهت صلاحية الصفحة',
        429 => 'طلبات كثيرة',
        500 => 'حدث خطأ',
        503 => 'الخدمة غير متاحة مؤقتًا',
    ];

    foreach ($titles as $status => $title) {
        $this->get('/test-errors/'.$status)
            ->assertStatus($status)
            ->assertSee($title)
            ->assertSee('dir="rtl"', false)
            ->assertDontSee('RuntimeException');
    }
});

it('uses the authenticated dashboard shell and navigation for dashboard errors', function () {
    $admin = User::factory()->admin()->create();
    Route::get('/dashboard/test-error', function () {
        abort(403);
    })->middleware('admin');

    $this->actingAs($admin, 'admin')
        ->get('/dashboard/test-error')
        ->assertForbidden()
        ->assertSee('غير مصرح')
        ->assertSee('لوحة التحكم');
});
