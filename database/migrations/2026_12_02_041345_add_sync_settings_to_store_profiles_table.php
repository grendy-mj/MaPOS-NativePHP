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
        Schema::table('store_profiles', function (Blueprint $table) {
            $table->string('sync_server_url', 255)->nullable()->after('kasir_max_refund');
            $table->text('sync_api_token')->nullable()->after('sync_server_url');
            $table->string('sync_branch_id', 60)->nullable()->after('sync_api_token');
            $table->string('sync_branch_name', 100)->nullable()->after('sync_branch_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('store_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'sync_server_url',
                'sync_api_token',
                'sync_branch_id',
                'sync_branch_name',
            ]);
        });
    }
};
