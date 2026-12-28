<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('provider_reference')->nullable()->index();
            $table->string('status', 32)->default('pending'); // pending | paid | failed | expired | refunded
            $table->unsignedInteger('amount');
            $table->string('currency', 3)->default('IDR');
            $table->text('payment_url')->nullable();
            $table->json('last_webhook_payload')->nullable();
            $table->unsignedInteger('webhook_events_count')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('currency', 3)->default('IDR');
            $table->string('status', 32)->default('completed'); // pending | completed | failed
            $table->text('reason');
            $table->string('idempotency_key')->unique();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
    }
};
