<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_id');
            $table->foreignUlid('gateway_id');
            $table->unsignedInteger('attempt_number');
            $table->string('status', 32)->default('pending');
            $table->string('gateway_reference')->nullable();
            $table->string('idempotency_key')->unique();
            $table->text('checkout_url')->nullable();
            $table->json('request_data')->nullable();
            $table->json('response_data')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['payment_id', 'attempt_number']);
            $table->unique(['gateway_id', 'gateway_reference']);
            $table->index(['payment_id', 'status']);

            $table->foreign('payment_id')->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('gateway_id')->references('id')->on('payment_gateways')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
