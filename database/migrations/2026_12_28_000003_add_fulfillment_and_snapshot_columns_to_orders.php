<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('currency', 3)->default('IDR')->after('total_amount');
            $table->string('idempotency_key')->nullable()->unique()->after('session_key');
            $table->string('payment_status')->default('pending')->after('status');
            $table->string('fulfillment_status')->default('unfulfilled')->after('payment_status');
            $table->string('tracking_number')->nullable()->after('fulfillment_status');
            $table->string('carrier')->nullable()->after('tracking_number');
            $table->timestamp('packed_at')->nullable()->after('carrier');
            $table->timestamp('shipped_at')->nullable()->after('packed_at');
            $table->timestamp('delivered_at')->nullable()->after('shipped_at');
            $table->timestamp('cancelled_at')->nullable()->after('delivered_at');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('sku')->nullable()->after('product_name');
            $table->string('currency', 3)->default('IDR')->after('price');
            $table->unsignedInteger('line_total')->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn([
                'currency',
                'idempotency_key',
                'payment_status',
                'fulfillment_status',
                'tracking_number',
                'carrier',
                'packed_at',
                'shipped_at',
                'delivered_at',
                'cancelled_at',
            ]);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['sku', 'currency', 'line_total']);
        });
    }
};
