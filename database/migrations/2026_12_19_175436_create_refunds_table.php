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
        Schema::create('refunds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_id');
            $table->foreignUlid('payment_attempt_id');
            $table->string('gateway_refund_id')->nullable();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('status', 32)->default('pending');
            $table->text('reason')->nullable();
            $table->string('idempotency_key')->unique();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['payment_id', 'status']);
            $table->index('payment_attempt_id');

            $table->foreign('payment_id')->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('payment_attempt_id')->references('id')->on('payment_attempts')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
