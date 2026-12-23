<?php

use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\CustomerLogoutController;
use App\Http\Controllers\Dashboard\ProfileController;
use App\Http\Controllers\Dashboard\UserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Storefront\HomeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Storefront
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::view('/login', 'auth.login')->middleware('guest:web')->name('login');
Route::view('/register', 'auth.register')->middleware('guest:web')->name('register');
Route::view('/profile', 'profile.show')->middleware('auth:web')->name('profile.show');

Route::get('/notifications', [NotificationController::class, 'index'])->middleware('auth:web')->name('notifications.index');

Route::post('/logout', [CustomerLogoutController::class, 'destroy'])
    ->middleware('auth:web')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Administration Authentication
|--------------------------------------------------------------------------
*/

Route::view('/admin/login', 'admin.auth.login')->middleware('guest:admin')->name('admin.login');

Route::post('/admin/logout', [AdminLoginController::class, 'destroy'])
    ->middleware('auth:admin')
    ->name('admin.logout');

/*
|--------------------------------------------------------------------------
| Administration
|--------------------------------------------------------------------------
*/

Route::prefix('dashboard')->name('dashboard.')->middleware(['auth:admin', 'admin'])->group(function () {
    Route::view('/', 'dashboard.index')->name('index');

    Route::prefix('products')->name('products.')->group(function () {
        Route::view('/', 'dashboard.products.index')->name('index');
        Route::view('/create', 'dashboard.products.create')->name('create');
    });

    Route::view('/orders', 'dashboard.orders.index')->name('orders.index');
    Route::view('/payments', 'dashboard.payments.index')->name('payments.index');
    Route::view('/refunds', 'dashboard.refunds.index')->name('refunds.index');

    Route::get('/notifications', [NotificationController::class, 'dashboard'])->name('notifications.index');

    Route::prefix('gateways')->name('gateways.')->group(function () {
        Route::view('/', 'dashboard.gateways.index')->name('index');
        Route::view('/webhooks', 'dashboard.gateways.webhooks')->name('webhooks');
    });

    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/{user}/edit', 'edit')->name('edit');
    });

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::view('/settings', 'dashboard.settings')->name('settings');
});
