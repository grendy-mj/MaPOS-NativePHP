<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SyncBatchApplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    public function __construct(
        protected SyncBatchApplier $applier,
    ) {}

    /**
     * Handshake endpoint to verify server connectivity and API token.
     */
    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'MaPOS Sync Server is online.',
            'server_time' => now()->toIso8601String(),
            'app_name' => config('app.name'),
            'app_version' => config('nativephp.version', '1.1.2'),
        ]);
    }

    /**
     * Receive sales batch from desktop client with idempotent stock deduction.
     */
    public function syncSales(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sales' => ['required', 'array'],
            'sales.*.id' => ['required', 'string'],
            'sales.*.no_transaksi' => ['required', 'string'],
            'sales.*.kasir_id' => ['nullable', 'integer'],
            'sales.*.kasir_email' => ['nullable', 'string'],
            'sales.*.cash_shift_id' => ['nullable', 'string'],
            'sales.*.customer_id' => ['nullable', 'string'],
            'sales.*.waktu' => ['required'],
            'sales.*.total' => ['required', 'numeric'],
            'sales.*.bayar' => ['required', 'numeric'],
            'sales.*.kembali' => ['required', 'numeric'],
            'sales.*.metode_pembayaran' => ['nullable', 'string', 'max:20'],
            'sales.*.status_pembayaran' => ['nullable', 'string', 'max:20'],
            'sales.*.sisa_piutang' => ['nullable', 'numeric'],
            'sales.*.poin_didapat' => ['nullable', 'integer'],
            'sales.*.poin_dipakai' => ['nullable', 'integer'],
            'sales.*.potongan_poin' => ['nullable', 'numeric'],
            'sales.*.is_dropship' => ['nullable', 'boolean'],
            'sales.*.dropshipper_id' => ['nullable', 'string'],
            'sales.*.dropship_penerima_nama' => ['nullable', 'string', 'max:150'],
            'sales.*.dropship_penerima_telepon' => ['nullable', 'string', 'max:50'],
            'sales.*.dropship_penerima_alamat' => ['nullable', 'string'],
            'sales.*.updated_at' => ['nullable', 'string'],
            'sales.*.deleted_at' => ['nullable', 'string'],
            'sales.*.items' => ['required', 'array'],
            'sales.*.items.*.id' => ['required', 'string'],
            'sales.*.items.*.product_id' => ['required', 'string'],
            'sales.*.items.*.kode_produk' => ['required', 'string'],
            'sales.*.items.*.nama_produk' => ['required', 'string'],
            'sales.*.items.*.qty' => ['required', 'integer'],
            'sales.*.items.*.harga_satuan' => ['required', 'numeric'],
            'sales.*.items.*.subtotal' => ['required', 'numeric'],
        ]);

        $syncedIds = [];

        DB::transaction(function () use ($validated, &$syncedIds): void {
            $syncedIds = $this->applier->upsertSales($validated['sales'], deductStock: true);
        });

        return response()->json([
            'status' => 'success',
            'message' => count($syncedIds).' sales synced successfully.',
            'synced_ids' => $syncedIds,
        ]);
    }

    /**
     * Receive full operational and master records from desktop client in FK order.
     */
    public function syncBatch(Request $request): JsonResponse
    {
        $payload = $request->all();
        $result = $this->applier->apply(
            $payload,
            deductStockOnNewSales: true
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Batch data synced successfully.',
            'counts' => $result['counts'],
            'synced_sale_ids' => $result['synced_sale_ids'],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Download products, categories, master data, and operational records updated since given timestamp.
     */
    public function getCatalog(Request $request): JsonResponse
    {
        $since = $request->query('since');

        return response()->json($this->applier->exportPayload(
            since: is_string($since) && $since !== '' ? $since : null,
            onlyUnsyncedSales: false
        ));
    }
}
