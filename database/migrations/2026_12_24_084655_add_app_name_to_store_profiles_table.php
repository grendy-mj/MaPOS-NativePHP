<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_profiles', function (Blueprint $table): void {
            $table->string('app_name', 60)->nullable()->default('MaPOS')->after('nama_toko');
        });
    }

    public function down(): void
    {
        Schema::table('store_profiles', function (Blueprint $table): void {
            $table->dropColumn('app_name');
        });
    }
};
