<?php

use App\Http\Controllers\Api\V1\OrderPaymentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->middleware('auth:sanctum')->group(function (): void {
    Route::post('/orders/{order}/payment', [OrderPaymentController::class, 'store'])
        ->middleware('throttle:payment-initiation')
        ->name('api.v1.orders.payment.store');
    Route::get('/orders/{order}/payment', [OrderPaymentController::class, 'show'])->name('api.v1.orders.payment.show');
});

Route::get('/_debug-db', function () {
    return response()->json([
        'config_default' => config('database.default'),
        'env_helper' => env('DB_CONNECTION'),
        'getenv' => getenv('DB_CONNECTION'),
        'server' => $_SERVER['DB_CONNECTION'] ?? null,
        'environment' => $_ENV['DB_CONNECTION'] ?? null,
        'php_sapi' => PHP_SAPI,
        'config_cached' => app()->configurationIsCached(),
    ]);
});
