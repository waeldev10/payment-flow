<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Storefront
|--------------------------------------------------------------------------
*/

Route::view('/', 'home')->name('home');
Route::view('/login', 'auth.login')->name('login');
Route::view('/register', 'auth.register')->name('register');
Route::view('/profile', 'profile.show')->name('profile.show');

/*
|--------------------------------------------------------------------------
| Administration
|--------------------------------------------------------------------------
*/

Route::view('/admin/login', 'admin.auth.login')->name('admin.login');

Route::prefix('dashboard')->name('dashboard.')->group(function () {
    Route::view('/', 'dashboard.index')->name('index');

    Route::prefix('products')->name('products.')->group(function () {
        Route::view('/', 'dashboard.products.index')->name('index');
        Route::view('/create', 'dashboard.products.create')->name('create');
    });

    Route::view('/orders', 'dashboard.orders.index')->name('orders.index');
    Route::view('/payments', 'dashboard.payments.index')->name('payments.index');
    Route::view('/refunds', 'dashboard.refunds.index')->name('refunds.index');

    Route::prefix('gateways')->name('gateways.')->group(function () {
        Route::view('/', 'dashboard.gateways.index')->name('index');
        Route::view('/webhooks', 'dashboard.gateways.webhooks')->name('webhooks');
    });

    Route::prefix('users')->name('users.')->group(function () {
        Route::view('/', 'dashboard.users.index')->name('index');
        Route::view('/create', 'dashboard.users.create')->name('create');
    });

    Route::view('/profile', 'dashboard.profile.show')->name('profile.show');
    Route::view('/settings', 'dashboard.settings')->name('settings');
});
