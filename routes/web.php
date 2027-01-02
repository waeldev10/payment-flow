<?php

use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\CustomerLogoutController;
use App\Http\Controllers\Dashboard\GatewayController;
use App\Http\Controllers\Dashboard\OrderController;
use App\Http\Controllers\Dashboard\PageController as DashboardPageController;
use App\Http\Controllers\Dashboard\PaymentController;
use App\Http\Controllers\Dashboard\ProductController as DashboardProductController;
use App\Http\Controllers\Dashboard\ProfileController;
use App\Http\Controllers\Dashboard\RefundController;
use App\Http\Controllers\Dashboard\SettingsController;
use App\Http\Controllers\Dashboard\UserController;
use App\Http\Controllers\Dashboard\WebhookController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Payments\StripeWebhookController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\OrderController as StorefrontOrderController;
use App\Http\Controllers\Storefront\PageController as StorefrontPageController;
use App\Http\Controllers\Storefront\ProductController as StorefrontProductController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');

/*
|--------------------------------------------------------------------------
| Storefront
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/products', [StorefrontProductController::class, 'index'])->name('products.index');
Route::get('/products/{product}', [StorefrontProductController::class, 'show'])->name('products.show');
Route::post('/products/{product}/orders', [StorefrontProductController::class, 'storeOrder'])->middleware('auth:web')->name('products.orders.store');
Route::get('/orders', [StorefrontOrderController::class, 'index'])->middleware('auth:web')->name('orders.index');
Route::get('/orders/{order}', [StorefrontOrderController::class, 'show'])->middleware('auth:web')->name('orders.show');
Route::post('/orders/{order}/payment', [StorefrontOrderController::class, 'pay'])->middleware(['auth:web', 'throttle:payment-initiation'])->name('orders.payment');
Route::get('/orders/{order}/payment/return', [StorefrontOrderController::class, 'paymentReturn'])->middleware('auth:web')->name('orders.payment.return');

Route::controller(StorefrontPageController::class)->group(function () {
    Route::get('/login', 'login')->middleware('guest:web')->name('login');
    Route::get('/register', 'register')->middleware('guest:web')->name('register');
    Route::get('/profile', 'profile')->middleware('auth:web')->name('profile.show');
});

Route::get('/notifications', [NotificationController::class, 'index'])->middleware('auth:web')->name('notifications.index');

Route::post('/logout', [CustomerLogoutController::class, 'destroy'])
    ->middleware('auth:web')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Administration Authentication
|--------------------------------------------------------------------------
*/

Route::get('/admin/login', [AdminLoginController::class, 'create'])->middleware('guest:admin')->name('admin.login');

Route::post('/admin/logout', [AdminLoginController::class, 'destroy'])
    ->middleware('auth:admin')
    ->name('admin.logout');

/*
|--------------------------------------------------------------------------
| Administration
|--------------------------------------------------------------------------
*/

Route::prefix('dashboard')->name('dashboard.')->middleware(['admin'])->group(function () {
    Route::controller(DashboardPageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
    });

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::post('/payments/{payment}/refunds', [RefundController::class, 'store'])->name('payments.refunds.store');
    Route::get('/refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::get('/gateways/', [GatewayController::class, 'index'])->name('gateways.index');
    Route::get('/gateways/{gateway}/edit', [GatewayController::class, 'edit'])->name('gateways.edit');
    Route::patch('/gateways/{gateway}', [GatewayController::class, 'toggle'])->name('gateways.toggle');
    Route::get('/gateways/webhooks', [WebhookController::class, 'index'])->name('gateways.webhooks');
    Route::get('/gateways/webhooks/{event}', [WebhookController::class, 'show'])->name('gateways.webhooks.show');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');

    Route::controller(DashboardProductController::class)->prefix('products')->name('products.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/{product}/edit', 'edit')->name('edit');
        Route::get('/{product}', 'show')->name('show');
    });

    Route::get('/notifications', [NotificationController::class, 'dashboard'])->name('notifications.index');

    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/{user}/edit', 'edit')->name('edit');
    });

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
});
