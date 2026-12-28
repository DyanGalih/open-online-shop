<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('subtotal_amount')->default(0)->after('shipping_address');
            $table->unsignedInteger('shipping_amount')->default(0)->after('subtotal_amount');
            $table->unsignedInteger('tax_amount')->default(0)->after('shipping_amount');
            $table->unsignedInteger('discount_amount')->default(0)->after('tax_amount');
            $table->string('discount_code')->nullable()->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'subtotal_amount',
                'shipping_amount',
                'tax_amount',
                'discount_amount',
                'discount_code',
            ]);
        });
    }
};
