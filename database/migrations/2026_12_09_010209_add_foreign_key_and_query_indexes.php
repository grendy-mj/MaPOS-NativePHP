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
        Schema::table('products', function (Blueprint $table) {
            $table->index('golongan_id', 'products_golongan_id_index');
            $table->index(['stok', 'min_stok'], 'products_stok_min_stok_index');
        });

        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->index(['user_id', 'status', 'waktu_buka'], 'cash_shifts_user_status_buka_index');
            $table->index('employee_id', 'cash_shifts_employee_id_index');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->index('cash_shift_id', 'sales_cash_shift_id_index');
            $table->index('customer_id', 'sales_customer_id_index');
            $table->index('kasir_id', 'sales_kasir_id_index');
            $table->index('status_pembayaran', 'sales_status_pembayaran_index');
            $table->index('metode_pembayaran', 'sales_metode_pembayaran_index');
            $table->index(['synced_at', 'created_at'], 'sales_synced_at_created_at_index');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->index('sale_id', 'sale_items_sale_id_index');
            $table->index('product_id', 'sale_items_product_id_index');
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->index('sale_id', 'sale_returns_sale_id_index');
            $table->index('cash_shift_id', 'sale_returns_cash_shift_id_index');
            $table->index('waktu', 'sale_returns_waktu_index');
        });

        Schema::table('sale_return_items', function (Blueprint $table) {
            $table->index('sale_return_id', 'sale_return_items_return_id_index');
            $table->index('sale_item_id', 'sale_return_items_sale_item_id_index');
            $table->index('product_id', 'sale_return_items_product_id_index');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->index(['status_pembayaran', 'tanggal'], 'purchases_status_tanggal_index');
            $table->index('user_id', 'purchases_user_id_index');
            $table->index('supplier_id', 'purchases_supplier_id_index');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->index('purchase_id', 'purchase_items_purchase_id_index');
            $table->index('product_id', 'purchase_items_product_id_index');
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->index('purchase_id', 'purchase_returns_purchase_id_index');
            $table->index('waktu', 'purchase_returns_waktu_index');
        });

        Schema::table('purchase_return_items', function (Blueprint $table) {
            $table->index('purchase_return_id', 'purchase_return_items_return_id_index');
            $table->index('purchase_item_id', 'purchase_return_items_purchase_item_id_index');
        });

        Schema::table('pengeluarans', function (Blueprint $table) {
            $table->index('cash_shift_id', 'pengeluarans_cash_shift_id_index');
            $table->index('kategori', 'pengeluarans_kategori_index');
            $table->index(['employee_id', 'kategori', 'payroll_id', 'waktu'], 'pengeluarans_kasbon_lookup_index');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index('product_id', 'stock_movements_product_id_index');
            $table->index(['jenis', 'created_at'], 'stock_movements_jenis_created_index');
            $table->index(['product_id', 'jenis', 'referensi_id'], 'stock_movements_ref_dedup_index');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->index(['user_id', 'status_aktif'], 'employees_user_status_index');
            $table->index(['status_aktif', 'nama'], 'employees_status_nama_index');
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->index(['employee_id', 'periode_bulan'], 'payrolls_employee_periode_index');
            $table->index(['periode_bulan', 'status'], 'payrolls_periode_status_index');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->index('piutang_berjalan', 'customers_piutang_berjalan_index');
            $table->index('nama', 'customers_nama_index');
        });

        Schema::table('dropshippers', function (Blueprint $table) {
            $table->index('status_aktif', 'dropshippers_status_aktif_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_golongan_id_index');
            $table->dropIndex('products_stok_min_stok_index');
        });

        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->dropIndex('cash_shifts_user_status_buka_index');
            $table->dropIndex('cash_shifts_employee_id_index');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('sales_cash_shift_id_index');
            $table->dropIndex('sales_customer_id_index');
            $table->dropIndex('sales_kasir_id_index');
            $table->dropIndex('sales_status_pembayaran_index');
            $table->dropIndex('sales_metode_pembayaran_index');
            $table->dropIndex('sales_synced_at_created_at_index');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropIndex('sale_items_sale_id_index');
            $table->dropIndex('sale_items_product_id_index');
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropIndex('sale_returns_sale_id_index');
            $table->dropIndex('sale_returns_cash_shift_id_index');
            $table->dropIndex('sale_returns_waktu_index');
        });

        Schema::table('sale_return_items', function (Blueprint $table) {
            $table->dropIndex('sale_return_items_return_id_index');
            $table->dropIndex('sale_return_items_sale_item_id_index');
            $table->dropIndex('sale_return_items_product_id_index');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex('purchases_status_tanggal_index');
            $table->dropIndex('purchases_user_id_index');
            $table->dropIndex('purchases_supplier_id_index');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropIndex('purchase_items_purchase_id_index');
            $table->dropIndex('purchase_items_product_id_index');
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->dropIndex('purchase_returns_purchase_id_index');
            $table->dropIndex('purchase_returns_waktu_index');
        });

        Schema::table('purchase_return_items', function (Blueprint $table) {
            $table->dropIndex('purchase_return_items_return_id_index');
            $table->dropIndex('purchase_return_items_purchase_item_id_index');
        });

        Schema::table('pengeluarans', function (Blueprint $table) {
            $table->dropIndex('pengeluarans_cash_shift_id_index');
            $table->dropIndex('pengeluarans_kategori_index');
            $table->dropIndex('pengeluarans_kasbon_lookup_index');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex('stock_movements_product_id_index');
            $table->dropIndex('stock_movements_jenis_created_index');
            $table->dropIndex('stock_movements_ref_dedup_index');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex('employees_user_status_index');
            $table->dropIndex('employees_status_nama_index');
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropIndex('payrolls_employee_periode_index');
            $table->dropIndex('payrolls_periode_status_index');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_piutang_berjalan_index');
            $table->dropIndex('customers_nama_index');
        });

        Schema::table('dropshippers', function (Blueprint $table) {
            $table->dropIndex('dropshippers_status_aktif_index');
        });
    }
};
