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
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('gateway_id');
            $table->string('event_id');
            $table->string('event_type');
            $table->foreignUlid('payment_attempt_id')->nullable();
            $table->foreignUlid('refund_id')->nullable();
            $table->json('payload');
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['gateway_id', 'event_id']);
            $table->index(['status', 'created_at']);

            $table->foreign('gateway_id')->references('id')->on('payment_gateways')->restrictOnDelete();
            $table->foreign('payment_attempt_id')->references('id')->on('payment_attempts')->restrictOnDelete();
            $table->foreign('refund_id')->references('id')->on('refunds')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
