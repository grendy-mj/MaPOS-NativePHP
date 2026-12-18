<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_profiles', function (Blueprint $table): void {
            $table->boolean('qris_enabled')->default(false)->after('kasir_max_refund');
            $table->string('qris_mode', 20)->default('manual_dynamic')->after('qris_enabled');
            $table->text('qris_static_payload')->nullable()->after('qris_mode');
            $table->string('qris_merchant_name', 100)->nullable()->after('qris_static_payload');
            $table->string('qris_merchant_city', 100)->nullable()->after('qris_merchant_name');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->string('payment_reference', 100)->nullable()->after('metode_pembayaran');
        });
    }

    public function down(): void
    {
        Schema::table('store_profiles', function (Blueprint $table): void {
            $table->dropColumn([
                'qris_enabled',
                'qris_mode',
                'qris_static_payload',
                'qris_merchant_name',
                'qris_merchant_city',
            ]);
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn('payment_reference');
        });
    }
};
