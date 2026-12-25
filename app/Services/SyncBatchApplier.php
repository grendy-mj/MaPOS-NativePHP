<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Dropshipper;
use App\Models\Employee;
use App\Models\Golongan;
use App\Models\Jabatan;
use App\Models\Payroll;
use App\Models\Pengeluaran;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockMovement;
use App\Models\StoreProfile;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SyncBatchApplier
{
    /**
     * Build a full or incremental snapshot payload of master and operational records.
     *
     * @return array<string, mixed>
     */
    public function exportPayload(?string $since = null, bool $onlyUnsyncedSales = false, ?string $branchId = null): array
    {
        $sinceTimestamp = $this->normalizeSinceTimestamp($since);

        $applySince = static function ($query) use ($sinceTimestamp) {
            return $sinceTimestamp ? $query->where('updated_at', '>=', $sinceTimestamp) : $query;
        };

        $salesQuery = Sale::withTrashed()->with(['items', 'kasir:id,email'])->orderBy('created_at', 'asc');
        if ($onlyUnsyncedSales) {
            $salesQuery->whereNull('synced_at');
        } else {
            $applySince($salesQuery);
        }

        $products = $applySince(Product::withTrashed()->with('golongan:id,kode_golongan,nama_golongan'))->get();

        $payload = [
            'status' => 'success',
            'server_time' => now()->toIso8601String(),
            'count' => $products->count(),
            'users' => User::query()
                ->select(['name', 'email', 'role', 'password', 'updated_at'])
                ->get()
                ->map(fn (User $user): array => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role?->value ?? (string) $user->role,
                    'password' => $user->password,
                    'updated_at' => $user->updated_at?->toIso8601String(),
                ])
                ->toArray(),
            'golongans' => $applySince(Golongan::withTrashed())->get()->toArray(),
            'products' => $products->toArray(),
            'jabatans' => $applySince(Jabatan::withTrashed())->get()->toArray(),
            'employees' => $applySince(Employee::withTrashed()->with('user:id,email'))->get()->toArray(),
            'customers' => $applySince(Customer::withTrashed())->get()->toArray(),
            'dropshippers' => $applySince(Dropshipper::withTrashed())->get()->toArray(),
            'suppliers' => $applySince(Supplier::withTrashed())->get()->toArray(),
            'store_profile' => $this->exportStoreProfilePayload(),
            'cash_shifts' => $applySince(CashShift::withTrashed()->with('user:id,email'))->get()->toArray(),
            'sales' => $salesQuery->get()->map(fn (Sale $sale): array => $this->mapSaleToPayload($sale))->toArray(),
            'purchases' => $applySince(Purchase::withTrashed()->with(['items', 'user:id,email', 'supplier:id,nama']))->get()->toArray(),
            'sale_payments' => $applySince(SalePayment::query()->with(['user:id,email', 'sale:id,no_transaksi', 'customer:id,kode_member']))->get()->toArray(),
            'purchase_payments' => $applySince(PurchasePayment::query()->with(['user:id,email', 'purchase:id,no_faktur']))->get()->toArray(),
            'sale_returns' => $applySince(SaleReturn::withTrashed()->with(['items', 'user:id,email', 'sale:id,no_transaksi']))->get()->toArray(),
            'purchase_returns' => $applySince(PurchaseReturn::withTrashed()->with(['items', 'user:id,email', 'purchase:id,no_faktur']))->get()->toArray(),
            'payrolls' => $applySince(Payroll::withTrashed()->with('user:id,email'))->get()->toArray(),
            'pengeluarans' => $applySince(Pengeluaran::withTrashed()->with('user:id,email'))->get()->toArray(),
            'stock_movements' => $applySince(StockMovement::query()->with('product:id,kode_produk'))->get()->toArray(),
        ];

        if ($branchId !== null) {
            $payload['branch_id'] = $branchId;
        }

        return $payload;
    }

    /**
     * Apply incoming master and operational records in FK order with unique-key matching and ID remapping.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $protectedStockProductIds
     * @return array{counts: array<string, int>, synced_sale_ids: list<string>}
     */
    public function apply(array $payload, bool $deductStockOnNewSales = false, array $protectedStockProductIds = [], bool $allowPrivilegedSync = true): array
    {
        $fallbackUserId = $this->resolveFallbackUserId();
        $counts = [];
        $syncedSaleIds = [];

        DB::transaction(function () use ($payload, $fallbackUserId, $deductStockOnNewSales, $protectedStockProductIds, $allowPrivilegedSync, &$counts, &$syncedSaleIds): void {
            if (! empty($payload['users']) && is_array($payload['users'])) {
                $counts['users'] = $this->syncUsers($payload['users'], $allowPrivilegedSync);
            }

            $userIdsByEmail = $this->loadUserIdsByEmail();

            $golonganMap = [];
            if (! empty($payload['golongans']) && is_array($payload['golongans'])) {
                $counts['golongans'] = $this->upsertUuidRows(Golongan::class, $payload['golongans'], true, fn (array $row): array => [
                    'kode_golongan' => $row['kode_golongan'],
                    'nama_golongan' => $row['nama_golongan'],
                ], 'kode_golongan', $golonganMap);
            }

            $productMap = [];
            $stockOverwrittenProductIds = [];
            if (! empty($payload['products']) && is_array($payload['products'])) {
                $counts['products'] = $this->upsertProducts(
                    $payload['products'],
                    $golonganMap,
                    $protectedStockProductIds,
                    $productMap,
                    $stockOverwrittenProductIds
                );
            }

            $jabatanMap = [];
            if (! empty($payload['jabatans']) && is_array($payload['jabatans'])) {
                $counts['jabatans'] = $this->upsertUuidRows(Jabatan::class, $payload['jabatans'], true, fn (array $row): array => [
                    'kode_jabatan' => $row['kode_jabatan'],
                    'nama_jabatan' => $row['nama_jabatan'],
                    'gaji_pokok_default' => $row['gaji_pokok_default'] ?? 0,
                    'tunjangan_default' => $row['tunjangan_default'] ?? 0,
                    'deskripsi' => $row['deskripsi'] ?? null,
                ], 'kode_jabatan', $jabatanMap);
            }

            $employeeMap = [];
            if (! empty($payload['employees']) && is_array($payload['employees'])) {
                $counts['employees'] = $this->upsertUuidRows(Employee::class, $payload['employees'], true, function (array $row) use ($userIdsByEmail, $fallbackUserId, $jabatanMap): ?array {
                    $jabatanId = $this->mapForeignId($row['jabatan_id'] ?? null, $jabatanMap);
                    if (! $jabatanId || ! Jabatan::withTrashed()->whereKey($jabatanId)->exists()) {
                        return null;
                    }

                    $email = $row['user']['email'] ?? $row['user_email'] ?? null;
                    $resolvedUserId = null;
                    if (! empty($email)) {
                        $resolvedUserId = $userIdsByEmail[strtolower((string) $email)] ?? null;
                    } elseif (! empty($row['user_id'])) {
                        $resolvedUserId = $this->resolveUserId((int) $row['user_id'], null, $userIdsByEmail, $fallbackUserId);
                    }

                    return [
                        'kode_karyawan' => $row['kode_karyawan'],
                        'jabatan_id' => $jabatanId,
                        'user_id' => $resolvedUserId,
                        'nama' => $row['nama'],
                        'telepon' => $row['telepon'] ?? null,
                        'alamat' => $row['alamat'] ?? null,
                        'tanggal_masuk' => $row['tanggal_masuk'] ?? null,
                        'gaji_pokok' => $row['gaji_pokok'] ?? 0,
                        'tunjangan' => $row['tunjangan'] ?? 0,
                        'status_aktif' => (bool) ($row['status_aktif'] ?? true),
                    ];
                }, 'kode_karyawan', $employeeMap);
            }

            $customerMap = [];
            if (! empty($payload['customers']) && is_array($payload['customers'])) {
                $counts['customers'] = $this->upsertUuidRows(Customer::class, $payload['customers'], true, fn (array $row): array => [
                    'kode_member' => $row['kode_member'],
                    'nama' => $row['nama'],
                    'telepon' => $row['telepon'] ?? null,
                    'alamat' => $row['alamat'] ?? null,
                    'poin' => $row['poin'] ?? 0,
                    'limit_kredit' => $row['limit_kredit'] ?? 0,
                    'piutang_berjalan' => $row['piutang_berjalan'] ?? 0,
                ], 'kode_member', $customerMap);
            }

            $dropshipperMap = [];
            if (! empty($payload['dropshippers']) && is_array($payload['dropshippers'])) {
                $counts['dropshippers'] = $this->upsertUuidRows(Dropshipper::class, $payload['dropshippers'], true, fn (array $row): array => [
                    'kode_dropshipper' => $row['kode_dropshipper'],
                    'nama' => $row['nama'],
                    'telepon' => $row['telepon'] ?? null,
                    'alamat' => $row['alamat'] ?? null,
                    'diskon_khusus' => $row['diskon_khusus'] ?? 0,
                    'status_aktif' => (bool) ($row['status_aktif'] ?? true),
                ], 'kode_dropshipper', $dropshipperMap);
            }

            $supplierMap = [];
            if (! empty($payload['suppliers']) && is_array($payload['suppliers'])) {
                $counts['suppliers'] = $this->upsertUuidRows(Supplier::class, $payload['suppliers'], true, fn (array $row): array => [
                    'nama' => $row['nama'],
                    'telepon' => $row['telepon'] ?? null,
                    'alamat' => $row['alamat'] ?? null,
                    'nama_kontak' => $row['nama_kontak'] ?? null,
                    'catatan' => $row['catatan'] ?? null,
                ], 'nama', $supplierMap);
            }

            if ($allowPrivilegedSync && ! empty($payload['store_profile']) && is_array($payload['store_profile'])) {
                $profile = StoreProfile::getProfile();
                if (! $this->isIncomingOlderThanExisting($payload['store_profile'], $profile)) {
                    $syncedLogoPath = $this->syncIncomingLogoPath($payload['store_profile'], $profile);
                    $this->saveSyncedRecord($profile, [
                        'nama_toko' => $payload['store_profile']['nama_toko'] ?? $profile->nama_toko,
                        'app_name' => array_key_exists('app_name', $payload['store_profile'])
                            ? (filled($payload['store_profile']['app_name']) ? trim((string) $payload['store_profile']['app_name']) : null)
                            : $profile->app_name,
                        'slogan' => $payload['store_profile']['slogan'] ?? $profile->slogan,
                        'alamat' => $payload['store_profile']['alamat'] ?? $profile->alamat,
                        'telepon' => $payload['store_profile']['telepon'] ?? $profile->telepon,
                        'email' => $payload['store_profile']['email'] ?? $profile->email,
                        'website' => $payload['store_profile']['website'] ?? $profile->website,
                        'footer_struk' => $payload['store_profile']['footer_struk'] ?? $profile->footer_struk,
                        'ukuran_kertas' => $payload['store_profile']['ukuran_kertas'] ?? $profile->ukuran_kertas,
                        'kasir_max_refund' => $payload['store_profile']['kasir_max_refund'] ?? $profile->kasir_max_refund,
                        'qris_enabled' => (bool) ($payload['store_profile']['qris_enabled'] ?? $profile->qris_enabled),
                        'qris_mode' => $payload['store_profile']['qris_mode'] ?? $profile->qris_mode,
                        'qris_static_payload' => $payload['store_profile']['qris_static_payload'] ?? $profile->qris_static_payload,
                        'qris_merchant_name' => $payload['store_profile']['qris_merchant_name'] ?? $profile->qris_merchant_name,
                        'qris_merchant_city' => $payload['store_profile']['qris_merchant_city'] ?? $profile->qris_merchant_city,
                        'logo_path' => $syncedLogoPath,
                    ], $payload['store_profile'], false);
                }
                $counts['store_profile'] = 1;
            }

            $shiftMap = [];
            if (! empty($payload['cash_shifts']) && is_array($payload['cash_shifts'])) {
                $counts['cash_shifts'] = $this->upsertUuidRows(CashShift::class, $payload['cash_shifts'], true, function (array $row) use ($userIdsByEmail, $fallbackUserId, $employeeMap): array {
                    $employeeId = $this->mapForeignId($row['employee_id'] ?? null, $employeeMap);
                    if ($employeeId && ! Employee::withTrashed()->whereKey($employeeId)->exists()) {
                        $employeeId = null;
                    }

                    return [
                        'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                        'employee_id' => $employeeId,
                        'nama_petugas' => $row['nama_petugas'] ?? null,
                        'waktu_buka' => $row['waktu_buka'],
                        'waktu_tutup' => $row['waktu_tutup'] ?? null,
                        'saldo_awal' => $row['saldo_awal'] ?? 0,
                        'saldo_akhir_sistem' => $row['saldo_akhir_sistem'] ?? 0,
                        'saldo_akhir_fisik' => $row['saldo_akhir_fisik'] ?? null,
                        'selisih' => $row['selisih'] ?? 0,
                        'status' => $row['status'] ?? 'open',
                        'catatan' => $row['catatan'] ?? null,
                    ];
                }, null, $shiftMap);
            }

            $saleMap = [];
            $saleItemMap = [];
            if (! empty($payload['sales']) && is_array($payload['sales'])) {
                $syncedSaleIds = $this->upsertSales($payload['sales'], $fallbackUserId, $deductStockOnNewSales, [
                    'shifts' => $shiftMap,
                    'customers' => $customerMap,
                    'dropshippers' => $dropshipperMap,
                    'products' => $productMap,
                    'stock_overwritten_products' => $stockOverwrittenProductIds,
                    'users' => $userIdsByEmail,
                ], $saleMap, $saleItemMap);
                $counts['sales'] = count($syncedSaleIds);
            }

            $purchaseMap = [];
            $purchaseItemMap = [];
            if (! empty($payload['purchases']) && is_array($payload['purchases'])) {
                $counts['purchases'] = $this->syncPurchases($payload['purchases'], $userIdsByEmail, $fallbackUserId, $supplierMap, $productMap, $purchaseMap, $purchaseItemMap);
            }

            if (! empty($payload['sale_payments']) && is_array($payload['sale_payments'])) {
                $counts['sale_payments'] = $this->upsertUuidRows(SalePayment::class, $payload['sale_payments'], false, function (array $row) use ($saleMap, $customerMap, $userIdsByEmail, $fallbackUserId): ?array {
                    $saleId = $this->resolveSyncedSaleId(
                        $row['sale_id'] ?? null,
                        $row['sale']['no_transaksi'] ?? $row['sale_no_transaksi'] ?? null,
                        $saleMap
                    );

                    if (! $saleId) {
                        return null;
                    }

                    $customerId = $this->mapForeignId($row['customer_id'] ?? null, $customerMap);
                    if ($customerId && ! Customer::withTrashed()->whereKey($customerId)->exists()) {
                        $kodeMember = $row['customer']['kode_member'] ?? null;
                        $customerId = $kodeMember ? Customer::withTrashed()->where('kode_member', $kodeMember)->value('id') : null;
                    }

                    return [
                        'sale_id' => $saleId,
                        'customer_id' => $customerId,
                        'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                        'jumlah' => $row['jumlah'],
                        'metode' => $row['metode'] ?? 'cash',
                        'catatan' => $row['catatan'] ?? null,
                        'waktu' => $row['waktu'],
                    ];
                });
            }

            if (! empty($payload['purchase_payments']) && is_array($payload['purchase_payments'])) {
                $counts['purchase_payments'] = $this->upsertUuidRows(PurchasePayment::class, $payload['purchase_payments'], false, function (array $row) use ($purchaseMap, $userIdsByEmail, $fallbackUserId): ?array {
                    $purchaseId = $this->resolveSyncedPurchaseId(
                        $row['purchase_id'] ?? null,
                        $row['purchase']['no_faktur'] ?? $row['purchase_no_faktur'] ?? null,
                        $purchaseMap
                    );

                    if (! $purchaseId) {
                        return null;
                    }

                    return [
                        'purchase_id' => $purchaseId,
                        'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                        'jumlah' => $row['jumlah'],
                        'metode' => $row['metode'] ?? 'cash',
                        'catatan' => $row['catatan'] ?? null,
                        'waktu' => $row['waktu'],
                    ];
                });
            }

            $saleReturnMap = [];
            if (! empty($payload['sale_returns']) && is_array($payload['sale_returns'])) {
                $counts['sale_returns'] = $this->syncSaleReturns($payload['sale_returns'], $userIdsByEmail, $fallbackUserId, $saleMap, $saleItemMap, $productMap, $shiftMap, $saleReturnMap);
            }

            $purchaseReturnMap = [];
            if (! empty($payload['purchase_returns']) && is_array($payload['purchase_returns'])) {
                $counts['purchase_returns'] = $this->syncPurchaseReturns($payload['purchase_returns'], $userIdsByEmail, $fallbackUserId, $purchaseMap, $purchaseItemMap, $productMap, $purchaseReturnMap);
            }

            $payrollMap = [];
            if (! empty($payload['payrolls']) && is_array($payload['payrolls'])) {
                $counts['payrolls'] = $this->upsertUuidRows(Payroll::class, $payload['payrolls'], true, function (array $row) use ($userIdsByEmail, $fallbackUserId, $employeeMap): ?array {
                    $employeeId = $this->mapForeignId($row['employee_id'] ?? null, $employeeMap);
                    if (! $employeeId || ! Employee::withTrashed()->whereKey($employeeId)->exists()) {
                        return null;
                    }

                    return [
                        'no_slip' => $row['no_slip'],
                        'employee_id' => $employeeId,
                        'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                        'periode_bulan' => $row['periode_bulan'],
                        'gaji_pokok' => $row['gaji_pokok'] ?? 0,
                        'tunjangan' => $row['tunjangan'] ?? 0,
                        'bonus' => $row['bonus'] ?? 0,
                        'potongan_kasbon' => $row['potongan_kasbon'] ?? 0,
                        'potongan_lain' => $row['potongan_lain'] ?? 0,
                        'total_diterima' => $row['total_diterima'] ?? 0,
                        'status' => $row['status'] ?? 'draft',
                        'tanggal_bayar' => $row['tanggal_bayar'] ?? null,
                        'catatan' => $row['catatan'] ?? null,
                    ];
                }, 'no_slip', $payrollMap);
            }

            if (! empty($payload['pengeluarans']) && is_array($payload['pengeluarans'])) {
                $counts['pengeluarans'] = $this->upsertUuidRows(Pengeluaran::class, $payload['pengeluarans'], true, function (array $row) use ($userIdsByEmail, $fallbackUserId, $employeeMap, $payrollMap, $shiftMap): array {
                    $employeeId = $this->mapForeignId($row['employee_id'] ?? null, $employeeMap);
                    if ($employeeId && ! Employee::withTrashed()->whereKey($employeeId)->exists()) {
                        $employeeId = null;
                    }

                    $payrollId = $this->mapForeignId($row['payroll_id'] ?? null, $payrollMap);
                    if ($payrollId && ! Payroll::withTrashed()->whereKey($payrollId)->exists()) {
                        $payrollId = null;
                    }

                    $cashShiftId = $this->mapForeignId($row['cash_shift_id'] ?? null, $shiftMap);
                    if ($cashShiftId && ! CashShift::withTrashed()->whereKey($cashShiftId)->exists()) {
                        $cashShiftId = null;
                    }

                    return [
                        'no_referensi' => $row['no_referensi'],
                        'kategori' => $row['kategori'],
                        'nama_karyawan' => $row['nama_karyawan'] ?? null,
                        'employee_id' => $employeeId,
                        'payroll_id' => $payrollId,
                        'nominal' => $row['nominal'] ?? 0,
                        'keterangan' => $row['keterangan'],
                        'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                        'cash_shift_id' => $cashShiftId,
                        'waktu' => $row['waktu'],
                    ];
                }, 'no_referensi');
            }

            if (! empty($payload['stock_movements']) && is_array($payload['stock_movements'])) {
                $counts['stock_movements'] = $this->syncStockMovements(
                    $payload['stock_movements'],
                    $productMap,
                    $saleMap,
                    $purchaseMap,
                    $saleReturnMap,
                    $purchaseReturnMap
                );
            }
        });

        return [
            'counts' => $counts,
            'synced_sale_ids' => $syncedSaleIds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mapSaleToPayload(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'no_transaksi' => $sale->no_transaksi,
            'kasir_id' => $sale->kasir_id,
            'kasir_email' => $sale->kasir?->email,
            'cash_shift_id' => $sale->cash_shift_id,
            'customer_id' => $sale->customer_id,
            'waktu' => $sale->waktu?->toIso8601String() ?? now()->toIso8601String(),
            'total' => (float) $sale->total,
            'bayar' => (float) $sale->bayar,
            'kembali' => (float) $sale->kembali,
            'metode_pembayaran' => $sale->metode_pembayaran ?? 'cash',
            'payment_reference' => $sale->payment_reference,
            'status_pembayaran' => $sale->status_pembayaran ?? 'lunas',
            'sisa_piutang' => (float) ($sale->sisa_piutang ?? 0),
            'poin_didapat' => (int) ($sale->poin_didapat ?? 0),
            'poin_dipakai' => (int) ($sale->poin_dipakai ?? 0),
            'potongan_poin' => (float) ($sale->potongan_poin ?? 0),
            'is_dropship' => (bool) ($sale->is_dropship ?? false),
            'dropshipper_id' => $sale->dropshipper_id,
            'dropship_penerima_nama' => $sale->dropship_penerima_nama,
            'dropship_penerima_telepon' => $sale->dropship_penerima_telepon,
            'dropship_penerima_alamat' => $sale->dropship_penerima_alamat,
            'synced_at' => $sale->synced_at?->toIso8601String(),
            'updated_at' => $sale->updated_at?->toIso8601String(),
            'deleted_at' => $sale->deleted_at?->toIso8601String(),
            'items' => $sale->items->map(function ($item): array {
                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'kode_produk' => $item->kode_produk,
                    'nama_produk' => $item->nama_produk,
                    'qty' => (int) $item->qty,
                    'harga_satuan' => (float) $item->harga_satuan,
                    'subtotal' => (float) $item->subtotal,
                ];
            })->toArray(),
        ];
    }

    /**
     * Upsert sales + sale_items in batch/endpoint and optionally deduct stock for brand-new sales.
     *
     * @param  array<int, array<string, mixed>>  $salesData
     * @param  array{shifts?: array<string, string>, customers?: array<string, string>, dropshippers?: array<string, string>, products?: array<string, string>, stock_overwritten_products?: list<string>, users?: array<string, int>}  $idMaps
     * @param  array<string, string>  $saleMap
     * @param  array<string, string>  $saleItemMap
     * @return list<string>
     */
    public function upsertSales(
        array $salesData,
        ?int $fallbackUserId = null,
        bool $deductStock = true,
        array $idMaps = [],
        array &$saleMap = [],
        array &$saleItemMap = [],
    ): array {
        $fallback = $fallbackUserId ?? $this->resolveFallbackUserId();
        $userIdsByEmail = $idMaps['users'] ?? $this->loadUserIdsByEmail();
        $shiftMap = $idMaps['shifts'] ?? [];
        $customerMap = $idMaps['customers'] ?? [];
        $dropshipperMap = $idMaps['dropshippers'] ?? [];
        $productMap = $idMaps['products'] ?? [];
        $stockOverwrittenProducts = $idMaps['stock_overwritten_products'] ?? [];
        $syncedIds = [];

        foreach ($salesData as $saleData) {
            if (empty($saleData['id'])) {
                continue;
            }

            $existingSale = Sale::withTrashed()->find($saleData['id'])
                ?? Sale::withTrashed()->where('no_transaksi', $saleData['no_transaksi'])->first();
            $isNewSale = $existingSale === null;

            if ($existingSale && $this->isIncomingOlderThanExisting($saleData, $existingSale)) {
                $saleMap[(string) $saleData['id']] = (string) $existingSale->id;
                $syncedIds[] = $saleData['id'];

                continue;
            }

            $sale = $existingSale ?? new Sale;
            if (! $existingSale) {
                $sale->id = $saleData['id'];
            }

            $mappedShiftId = $this->mapForeignId($saleData['cash_shift_id'] ?? null, $shiftMap);
            $cashShiftId = $mappedShiftId && CashShift::withTrashed()->whereKey($mappedShiftId)->exists()
                ? $mappedShiftId
                : null;

            $mappedCustomerId = $this->mapForeignId($saleData['customer_id'] ?? null, $customerMap);
            $customerId = $mappedCustomerId && Customer::withTrashed()->whereKey($mappedCustomerId)->exists()
                ? $mappedCustomerId
                : null;

            $mappedDropshipperId = $this->mapForeignId($saleData['dropshipper_id'] ?? null, $dropshipperMap);
            $dropshipperId = $mappedDropshipperId && Dropshipper::withTrashed()->whereKey($mappedDropshipperId)->exists()
                ? $mappedDropshipperId
                : null;

            $kasirEmail = $saleData['kasir']['email'] ?? $saleData['kasir_email'] ?? null;

            $this->saveSyncedRecord($sale, [
                'no_transaksi' => $saleData['no_transaksi'],
                'kasir_id' => $this->resolveUserId($saleData['kasir_id'] ?? null, $kasirEmail, $userIdsByEmail, $fallback),
                'cash_shift_id' => $cashShiftId,
                'customer_id' => $customerId,
                'waktu' => $saleData['waktu'],
                'total' => $saleData['total'],
                'bayar' => $saleData['bayar'],
                'kembali' => $saleData['kembali'],
                'metode_pembayaran' => $saleData['metode_pembayaran'] ?? 'cash',
                'payment_reference' => $saleData['payment_reference'] ?? null,
                'status_pembayaran' => $saleData['status_pembayaran'] ?? 'lunas',
                'sisa_piutang' => $saleData['sisa_piutang'] ?? 0,
                'poin_didapat' => $saleData['poin_didapat'] ?? 0,
                'poin_dipakai' => $saleData['poin_dipakai'] ?? 0,
                'potongan_poin' => $saleData['potongan_poin'] ?? 0,
                'is_dropship' => (bool) ($saleData['is_dropship'] ?? false),
                'dropshipper_id' => $dropshipperId,
                'dropship_penerima_nama' => $saleData['dropship_penerima_nama'] ?? null,
                'dropship_penerima_telepon' => $saleData['dropship_penerima_telepon'] ?? null,
                'dropship_penerima_alamat' => $saleData['dropship_penerima_alamat'] ?? null,
                'synced_at' => now(),
            ], $saleData);

            $saleMap[(string) $saleData['id']] = (string) $sale->id;

            foreach ($saleData['items'] ?? [] as $itemData) {
                $mappedProductId = $this->resolveSyncedProductId(
                    $itemData['product_id'] ?? null,
                    $itemData['kode_produk'] ?? null,
                    $productMap
                );

                if (! $mappedProductId || ! Product::withTrashed()->whereKey($mappedProductId)->exists()) {
                    continue;
                }

                $existingItem = SaleItem::find($itemData['id'])
                    ?? SaleItem::where('sale_id', $sale->id)->where('product_id', $mappedProductId)->first();

                $item = $existingItem ?? new SaleItem;
                if (! $existingItem) {
                    $item->id = $itemData['id'];
                }

                $item->fill([
                    'sale_id' => $sale->id,
                    'product_id' => $mappedProductId,
                    'kode_produk' => $itemData['kode_produk'],
                    'nama_produk' => $itemData['nama_produk'],
                    'qty' => $itemData['qty'],
                    'harga_satuan' => $itemData['harga_satuan'],
                    'subtotal' => $itemData['subtotal'],
                ]);
                $item->save();
                $saleItemMap[(string) $itemData['id']] = (string) $item->id;

                if ($deductStock && $isNewSale && ! in_array((string) $mappedProductId, $stockOverwrittenProducts, true)) {
                    $this->deductProductStockForSync((string) $mappedProductId, (int) $itemData['qty'], $sale);
                }
            }

            $syncedIds[] = $saleData['id'];
        }

        return $syncedIds;
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @param  array<string, string>  $golonganMap
     * @param  list<string>  $protectedStockProductIds
     * @param  array<string, string>  $productMap
     * @param  list<string>  $stockOverwrittenProductIds
     */
    protected function upsertProducts(
        array $products,
        array $golonganMap,
        array $protectedStockProductIds,
        array &$productMap,
        array &$stockOverwrittenProductIds = [],
    ): int {
        $count = 0;

        foreach ($products as $p) {
            if (empty($p['id'])) {
                continue;
            }

            $existing = Product::withTrashed()->find($p['id'])
                ?? Product::withTrashed()->where('kode_produk', $p['kode_produk'])->first();

            if ($existing && $this->isIncomingOlderThanExisting($p, $existing)) {
                $productMap[(string) $p['id']] = (string) $existing->id;
                $count++;

                continue;
            }

            $golonganId = $this->resolveSyncedGolonganId(
                $p['golongan_id'] ?? null,
                $p['golongan']['kode_golongan'] ?? null,
                $golonganMap
            );

            if (! $golonganId) {
                if ($existing) {
                    $productMap[(string) $p['id']] = (string) $existing->id;
                }

                continue;
            }

            $targetId = $existing ? (string) $existing->id : (string) $p['id'];
            $hasProtectedLocalStock = $existing && in_array($targetId, $protectedStockProductIds, true);

            $attributes = [
                'kode_produk' => $p['kode_produk'],
                'nama' => $p['nama'],
                'golongan_id' => $golonganId,
                'satuan' => $p['satuan'] ?? 'pcs',
                'harga_beli' => $p['harga_beli'] ?? 0,
                'harga_retail' => $p['harga_retail'] ?? 0,
                'harga_grosir_1' => $p['harga_grosir_1'] ?? null,
                'min_qty_grosir_1' => $p['min_qty_grosir_1'] ?? null,
                'harga_grosir_2' => $p['harga_grosir_2'] ?? null,
                'min_qty_grosir_2' => $p['min_qty_grosir_2'] ?? null,
                'harga_grosir_3' => $p['harga_grosir_3'] ?? null,
                'min_qty_grosir_3' => $p['min_qty_grosir_3'] ?? null,
                'diskon' => $p['diskon'] ?? 0,
                'promo_mulai' => $p['promo_mulai'] ?? null,
                'promo_sampai' => $p['promo_sampai'] ?? null,
                'min_stok' => $p['min_stok'] ?? 0,
            ];

            if (! $hasProtectedLocalStock) {
                $attributes['stok_etalase'] = $p['stok_etalase'] ?? 0;
                $attributes['stok_gudang'] = $p['stok_gudang'] ?? 0;
                $attributes['stok'] = $p['stok'] ?? 0;
            }

            $record = $existing ?? new Product;
            if (! $existing) {
                $record->id = $p['id'];
            }
            $this->saveSyncedRecord($record, $attributes, $p);

            if (! $hasProtectedLocalStock) {
                $stockOverwrittenProductIds[] = (string) $record->id;
            }

            $productMap[(string) $p['id']] = (string) $record->id;
            $count++;
        }

        return $count;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<int, array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): ?array<string, mixed>  $mapper
     * @param  array<string, string>  $idMap
     */
    protected function upsertUuidRows(
        string $modelClass,
        array $rows,
        bool $softDeletes,
        callable $mapper,
        ?string $uniqueColumn = null,
        array &$idMap = [],
    ): int {
        $count = 0;

        foreach ($rows as $row) {
            if (empty($row['id'])) {
                continue;
            }

            $query = $softDeletes ? $modelClass::withTrashed() : $modelClass::query();
            $existing = (clone $query)->find($row['id']);

            if (! $existing && $uniqueColumn !== null && ! empty($row[$uniqueColumn])) {
                $existing = (clone $query)->where($uniqueColumn, $row[$uniqueColumn])->first();
            }

            if ($existing && $this->isIncomingOlderThanExisting($row, $existing)) {
                $idMap[(string) $row['id']] = (string) $existing->getKey();
                $count++;

                continue;
            }

            $attributes = $mapper($row);
            if ($attributes === null) {
                if ($existing) {
                    $idMap[(string) $row['id']] = (string) $existing->getKey();
                }

                continue;
            }

            /** @var Model $record */
            $record = $existing ?? new $modelClass;
            if (! $existing) {
                $record->setAttribute('id', $row['id']);
            }

            $this->saveSyncedRecord($record, $attributes, $row, $softDeletes);

            $idMap[(string) $row['id']] = (string) $record->getKey();
            $count++;
        }

        return $count;
    }

    /**
     * Save model attributes while honoring incoming soft-deletes and source timestamps without ping-pong.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $row
     */
    protected function saveSyncedRecord(Model $record, array $attributes, array $row, bool $softDeletes = true): void
    {
        $record->fill($attributes);

        if ($softDeletes) {
            $deletedAt = null;
            if (! empty($row['deleted_at'])) {
                try {
                    $deletedAt = Carbon::parse((string) $row['deleted_at']);
                } catch (\Throwable) {
                    $deletedAt = null;
                }
            }
            $record->setAttribute('deleted_at', $deletedAt);
        }

        if (! empty($row['updated_at'])) {
            try {
                $updatedAt = Carbon::parse((string) $row['updated_at']);
                if (! $record->exists && ! empty($row['created_at'])) {
                    $record->setAttribute('created_at', Carbon::parse((string) $row['created_at']));
                } elseif (! $record->exists && empty($record->getAttribute('created_at'))) {
                    $record->setAttribute('created_at', $updatedAt);
                }
                $record->setAttribute('updated_at', $updatedAt);
                $record->timestamps = false;
                $record->save();
                $record->timestamps = true;

                return;
            } catch (\Throwable) {
                $record->timestamps = true;
            }
        }

        $record->save();
    }

    protected function normalizeSinceTimestamp(?string $since): ?string
    {
        if (blank($since)) {
            return null;
        }

        try {
            return Carbon::parse($since)->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function isIncomingOlderThanExisting(array $row, Model $existing): bool
    {
        if (empty($row['updated_at']) || empty($existing->getAttribute('updated_at'))) {
            return false;
        }

        try {
            return Carbon::parse($row['updated_at'])->lt(Carbon::parse($existing->getAttribute('updated_at')));
        } catch (\Throwable) {
            return false;
        }
    }

    protected function resolveFallbackUserId(): int
    {
        return (int) (User::query()->orderBy('id')->value('id') ?? 1);
    }

    /**
     * @return array<string, int>
     */
    protected function loadUserIdsByEmail(): array
    {
        $map = [];
        foreach (User::query()->select(['id', 'email'])->get() as $u) {
            $map[strtolower($u->email)] = (int) $u->id;
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $userIdsByEmail
     */
    protected function resolveUserFromRow(array $row, array $userIdsByEmail, int $fallbackUserId): int
    {
        $email = $row['user']['email'] ?? $row['user_email'] ?? null;

        return $this->resolveUserId(isset($row['user_id']) ? (int) $row['user_id'] : null, $email, $userIdsByEmail, $fallbackUserId);
    }

    /**
     * @param  array<string, int>  $userIdsByEmail
     */
    protected function resolveUserId(?int $userId, ?string $email, array $userIdsByEmail, int $fallbackUserId): int
    {
        if (! empty($email)) {
            return $userIdsByEmail[strtolower($email)] ?? $fallbackUserId;
        }

        if ($userId && User::whereKey($userId)->exists()) {
            return $userId;
        }

        return $fallbackUserId;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function syncUsers(array $rows, bool $allowPrivilegedSync = true): int
    {
        $count = 0;
        foreach ($rows as $row) {
            if (empty($row['email'])) {
                continue;
            }

            $incomingRole = (string) ($row['role'] ?? 'kasir');
            $incomingPassword = (is_string($row['password'] ?? null) && password_get_info($row['password'])['algo'] !== null)
                ? $row['password']
                : null;

            $user = User::whereRaw('LOWER(email) = ?', [strtolower((string) $row['email'])])->first();
            if ($user) {
                $existingRole = $user->role?->value ?? (string) $user->role;

                // Branch terminals cannot modify admin accounts or escalate roles on the central server.
                if (! $allowPrivilegedSync && $existingRole === 'admin') {
                    continue;
                }

                if ($this->isIncomingOlderThanExisting($row, $user)) {
                    $count++;

                    continue;
                }

                $attributes = [
                    'name' => $row['name'] ?? $user->name,
                ];

                if ($allowPrivilegedSync) {
                    $attributes['role'] = $incomingRole ?: $existingRole;
                }

                if ($incomingPassword !== null) {
                    $attributes['password'] = $incomingPassword;
                }

                $this->saveSyncedRecord($user, $attributes, $row, false);
            } else {
                // Branch terminals cannot create admin accounts on the central server.
                if (! $allowPrivilegedSync && $incomingRole === 'admin') {
                    continue;
                }

                $newUser = new User;
                $this->saveSyncedRecord($newUser, [
                    'name' => $row['name'] ?? 'Staff MaPOS',
                    'email' => $row['email'],
                    'role' => $allowPrivilegedSync ? $incomingRole : 'kasir',
                    'password' => $incomingPassword ?? Hash::make(Str::random(24)),
                    'email_verified_at' => now(),
                ], $row, false);
            }
            $count++;
        }

        return $count;
    }

    protected function deductProductStockForSync(string $productId, int $qty, Sale $sale): void
    {
        /** @var Product|null $product */
        $product = Product::lockForUpdate()->find($productId);
        if (! $product || $qty <= 0) {
            return;
        }

        $etalase = (int) $product->stok_etalase;
        $gudang = (int) $product->stok_gudang;

        if ($etalase >= $qty) {
            $product->stok_etalase = $etalase - $qty;
        } elseif ($etalase + $gudang >= $qty) {
            $sisa = $qty - $etalase;
            $product->stok_etalase = 0;
            $product->stok_gudang = max(0, $gudang - $sisa);
        }

        $product->stok = max(0, (int) $product->stok - $qty);
        $product->save();

        $movementExists = StockMovement::where('product_id', $product->id)
            ->where('jenis', StockMovementType::Penjualan)
            ->where('referensi_id', $sale->id)
            ->where('referensi_type', Sale::class)
            ->exists();

        if (! $movementExists) {
            StockMovement::create([
                'product_id' => $product->id,
                'jenis' => StockMovementType::Penjualan,
                'jumlah' => -$qty,
                'saldo_sesudah' => $product->stok,
                'keterangan' => "Sync POS {$sale->no_transaksi}",
                'referensi_id' => $sale->id,
                'referensi_type' => Sale::class,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, int>  $userIdsByEmail
     * @param  array<string, string>  $supplierMap
     * @param  array<string, string>  $productMap
     * @param  array<string, string>  $purchaseMap
     * @param  array<string, string>  $purchaseItemMap
     */
    protected function syncPurchases(
        array $rows,
        array $userIdsByEmail,
        int $fallbackUserId,
        array $supplierMap = [],
        array $productMap = [],
        array &$purchaseMap = [],
        array &$purchaseItemMap = [],
    ): int {
        $count = 0;
        foreach ($rows as $row) {
            if (empty($row['id'])) {
                continue;
            }

            $existingPurchase = Purchase::withTrashed()->find($row['id'])
                ?? Purchase::withTrashed()->where('no_faktur', $row['no_faktur'])->first();

            if ($existingPurchase && $this->isIncomingOlderThanExisting($row, $existingPurchase)) {
                $purchaseMap[(string) $row['id']] = (string) $existingPurchase->id;
                $count++;

                continue;
            }

            $purchase = $existingPurchase ?? new Purchase;
            if (! $existingPurchase) {
                $purchase->id = $row['id'];
            }

            $supplierId = $this->mapForeignId($row['supplier_id'] ?? null, $supplierMap);
            if ($supplierId && ! Supplier::withTrashed()->whereKey($supplierId)->exists()) {
                $supplierName = $row['supplier']['nama'] ?? $row['nama_supplier'] ?? null;
                $supplierId = $supplierName ? Supplier::withTrashed()->where('nama', $supplierName)->value('id') : null;
            }

            $this->saveSyncedRecord($purchase, [
                'no_faktur' => $row['no_faktur'],
                'supplier_id' => $supplierId,
                'nama_supplier' => $row['nama_supplier'],
                'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                'tanggal' => $row['tanggal'],
                'total' => $row['total'] ?? 0,
                'status_pembayaran' => $row['status_pembayaran'] ?? 'lunas',
                'jatuh_tempo' => $row['jatuh_tempo'] ?? null,
                'dibayar' => $row['dibayar'] ?? 0,
                'catatan' => $row['catatan'] ?? null,
            ], $row);
            $purchaseMap[(string) $row['id']] = (string) $purchase->id;

            foreach ($row['items'] ?? [] as $itemData) {
                $mappedProductId = $this->resolveSyncedProductId(
                    $itemData['product_id'] ?? null,
                    $itemData['kode_produk'] ?? null,
                    $productMap
                );

                if (! $mappedProductId || ! Product::withTrashed()->whereKey($mappedProductId)->exists()) {
                    continue;
                }

                $existingItem = PurchaseItem::find($itemData['id']);

                $item = $existingItem ?? new PurchaseItem;
                if (! $existingItem) {
                    $item->id = $itemData['id'];
                }

                $item->fill([
                    'purchase_id' => $purchase->id,
                    'product_id' => $mappedProductId,
                    'nama_produk' => $itemData['nama_produk'],
                    'qty' => $itemData['qty'],
                    'lokasi_tujuan' => $itemData['lokasi_tujuan'] ?? 'gudang',
                    'harga_beli' => $itemData['harga_beli'],
                    'subtotal' => $itemData['subtotal'],
                    'update_harga_beli_master' => (bool) ($itemData['update_harga_beli_master'] ?? false),
                ]);
                $item->save();
                $purchaseItemMap[(string) $itemData['id']] = (string) $item->id;
            }

            $count++;
        }

        return $count;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, int>  $userIdsByEmail
     * @param  array<string, string>  $saleMap
     * @param  array<string, string>  $saleItemMap
     * @param  array<string, string>  $productMap
     * @param  array<string, string>  $shiftMap
     * @param  array<string, string>  $saleReturnMap
     */
    protected function syncSaleReturns(
        array $rows,
        array $userIdsByEmail,
        int $fallbackUserId,
        array $saleMap = [],
        array $saleItemMap = [],
        array $productMap = [],
        array $shiftMap = [],
        array &$saleReturnMap = [],
    ): int {
        $count = 0;
        foreach ($rows as $row) {
            if (empty($row['id'])) {
                continue;
            }

            $existingReturn = SaleReturn::withTrashed()->find($row['id'])
                ?? SaleReturn::withTrashed()->where('no_retur', $row['no_retur'])->first();

            if ($existingReturn && $this->isIncomingOlderThanExisting($row, $existingReturn)) {
                $saleReturnMap[(string) $row['id']] = (string) $existingReturn->id;
                $count++;

                continue;
            }

            $saleId = $this->resolveSyncedSaleId(
                $row['sale_id'] ?? null,
                $row['sale']['no_transaksi'] ?? $row['sale_no_transaksi'] ?? null,
                $saleMap
            );

            if (! $saleId) {
                if ($existingReturn) {
                    $saleReturnMap[(string) $row['id']] = (string) $existingReturn->id;
                }

                continue;
            }

            $cashShiftId = $this->mapForeignId($row['cash_shift_id'] ?? null, $shiftMap);
            if ($cashShiftId && ! CashShift::withTrashed()->whereKey($cashShiftId)->exists()) {
                $cashShiftId = null;
            }

            $return = $existingReturn ?? new SaleReturn;
            if (! $existingReturn) {
                $return->id = $row['id'];
            }

            $this->saveSyncedRecord($return, [
                'no_retur' => $row['no_retur'],
                'sale_id' => $saleId,
                'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                'cash_shift_id' => $cashShiftId,
                'metode_refund' => $row['metode_refund'] ?? 'cash',
                'total_refund' => $row['total_refund'] ?? 0,
                'alasan' => $row['alasan'] ?? null,
                'waktu' => $row['waktu'],
            ], $row);
            $saleReturnMap[(string) $row['id']] = (string) $return->id;

            foreach ($row['items'] ?? [] as $itemData) {
                $mappedProductId = $this->resolveSyncedProductId(
                    $itemData['product_id'] ?? null,
                    $itemData['kode_produk'] ?? null,
                    $productMap
                );

                if (! $mappedProductId || ! Product::withTrashed()->whereKey($mappedProductId)->exists()) {
                    continue;
                }

                $mappedSaleItemId = $this->mapForeignId($itemData['sale_item_id'] ?? null, $saleItemMap);
                if (! $mappedSaleItemId || ! SaleItem::whereKey($mappedSaleItemId)->exists()) {
                    $mappedSaleItemId = SaleItem::where('sale_id', $return->sale_id)
                        ->where('product_id', $mappedProductId)
                        ->value('id');
                }

                if (! $mappedSaleItemId) {
                    continue;
                }

                $existingItem = SaleReturnItem::find($itemData['id'])
                    ?? SaleReturnItem::where('sale_return_id', $return->id)->where('sale_item_id', $mappedSaleItemId)->first();

                $item = $existingItem ?? new SaleReturnItem;
                if (! $existingItem) {
                    $item->id = $itemData['id'];
                }

                $item->fill([
                    'sale_return_id' => $return->id,
                    'sale_item_id' => $mappedSaleItemId,
                    'product_id' => $mappedProductId,
                    'nama_produk' => $itemData['nama_produk'],
                    'qty' => $itemData['qty'],
                    'harga_satuan' => $itemData['harga_satuan'],
                    'subtotal' => $itemData['subtotal'],
                ]);
                $item->save();
            }

            $count++;
        }

        return $count;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, int>  $userIdsByEmail
     * @param  array<string, string>  $purchaseMap
     * @param  array<string, string>  $purchaseItemMap
     * @param  array<string, string>  $productMap
     * @param  array<string, string>  $purchaseReturnMap
     */
    protected function syncPurchaseReturns(
        array $rows,
        array $userIdsByEmail,
        int $fallbackUserId,
        array $purchaseMap = [],
        array $purchaseItemMap = [],
        array $productMap = [],
        array &$purchaseReturnMap = [],
    ): int {
        $count = 0;
        foreach ($rows as $row) {
            if (empty($row['id'])) {
                continue;
            }

            $existingReturn = PurchaseReturn::withTrashed()->find($row['id'])
                ?? PurchaseReturn::withTrashed()->where('no_retur', $row['no_retur'])->first();

            if ($existingReturn && $this->isIncomingOlderThanExisting($row, $existingReturn)) {
                $purchaseReturnMap[(string) $row['id']] = (string) $existingReturn->id;
                $count++;

                continue;
            }

            $purchaseId = $this->resolveSyncedPurchaseId(
                $row['purchase_id'] ?? null,
                $row['purchase']['no_faktur'] ?? $row['purchase_no_faktur'] ?? null,
                $purchaseMap
            );

            if (! $purchaseId) {
                if ($existingReturn) {
                    $purchaseReturnMap[(string) $row['id']] = (string) $existingReturn->id;
                }

                continue;
            }

            $return = $existingReturn ?? new PurchaseReturn;
            if (! $existingReturn) {
                $return->id = $row['id'];
            }

            $this->saveSyncedRecord($return, [
                'no_retur' => $row['no_retur'],
                'purchase_id' => $purchaseId,
                'user_id' => $this->resolveUserFromRow($row, $userIdsByEmail, $fallbackUserId),
                'metode_pengembalian' => $row['metode_pengembalian'] ?? 'potong_hutang',
                'total_retur' => $row['total_retur'] ?? 0,
                'alasan' => $row['alasan'] ?? null,
                'waktu' => $row['waktu'],
            ], $row);
            $purchaseReturnMap[(string) $row['id']] = (string) $return->id;

            foreach ($row['items'] ?? [] as $itemData) {
                $mappedProductId = $this->resolveSyncedProductId(
                    $itemData['product_id'] ?? null,
                    $itemData['kode_produk'] ?? null,
                    $productMap
                );

                if (! $mappedProductId || ! Product::withTrashed()->whereKey($mappedProductId)->exists()) {
                    continue;
                }

                $mappedPurchaseItemId = $this->mapForeignId($itemData['purchase_item_id'] ?? null, $purchaseItemMap);
                if (! $mappedPurchaseItemId || ! PurchaseItem::whereKey($mappedPurchaseItemId)->exists()) {
                    $mappedPurchaseItemId = PurchaseItem::where('purchase_id', $return->purchase_id)
                        ->where('product_id', $mappedProductId)
                        ->value('id');
                }

                if (! $mappedPurchaseItemId) {
                    continue;
                }

                $existingItem = PurchaseReturnItem::find($itemData['id'])
                    ?? PurchaseReturnItem::where('purchase_return_id', $return->id)->where('purchase_item_id', $mappedPurchaseItemId)->first();

                $item = $existingItem ?? new PurchaseReturnItem;
                if (! $existingItem) {
                    $item->id = $itemData['id'];
                }

                $item->fill([
                    'purchase_return_id' => $return->id,
                    'purchase_item_id' => $mappedPurchaseItemId,
                    'product_id' => $mappedProductId,
                    'nama_produk' => $itemData['nama_produk'],
                    'qty' => $itemData['qty'],
                    'harga_beli' => $itemData['harga_beli'],
                    'subtotal' => $itemData['subtotal'],
                ]);
                $item->save();
            }

            $count++;
        }

        return $count;
    }

    /**
     * Sync stock movements with FK verification, reference remapping, and push/pull deduplication.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, string>  $productMap
     * @param  array<string, string>  $saleMap
     * @param  array<string, string>  $purchaseMap
     * @param  array<string, string>  $saleReturnMap
     * @param  array<string, string>  $purchaseReturnMap
     */
    protected function syncStockMovements(
        array $rows,
        array $productMap,
        array $saleMap,
        array $purchaseMap,
        array $saleReturnMap,
        array $purchaseReturnMap,
    ): int {
        $count = 0;

        foreach ($rows as $row) {
            if (empty($row['id'])) {
                continue;
            }

            $mappedProductId = $this->resolveSyncedProductId(
                $row['product_id'] ?? null,
                $row['product']['kode_produk'] ?? null,
                $productMap
            );

            if (! $mappedProductId || ! Product::withTrashed()->whereKey($mappedProductId)->exists()) {
                continue;
            }

            $rawRefId = $row['referensi_id'] ?? null;
            $mappedRefId = $rawRefId
                ? ($saleMap[$rawRefId] ?? $purchaseMap[$rawRefId] ?? $saleReturnMap[$rawRefId] ?? $purchaseReturnMap[$rawRefId] ?? $rawRefId)
                : null;
            $refType = $row['referensi_type'] ?? null;

            $existing = StockMovement::find($row['id']);
            if (! $existing && $mappedRefId && $refType) {
                $existing = StockMovement::where('product_id', $mappedProductId)
                    ->where('jenis', $row['jenis'])
                    ->where('referensi_id', $mappedRefId)
                    ->where('referensi_type', $refType)
                    ->first();
            }

            if ($existing && $this->isIncomingOlderThanExisting($row, $existing)) {
                $count++;

                continue;
            }

            $record = $existing ?? new StockMovement;
            if (! $existing) {
                $record->id = $row['id'];
            }

            $this->saveSyncedRecord($record, [
                'product_id' => $mappedProductId,
                'jenis' => $row['jenis'],
                'jumlah' => $row['jumlah'],
                'saldo_sesudah' => $row['saldo_sesudah'],
                'keterangan' => $row['keterangan'] ?? null,
                'referensi_id' => $mappedRefId,
                'referensi_type' => $refType,
            ], $row, false);

            $count++;
        }

        return $count;
    }

    /**
     * @param  array<string, string>  $idMap
     */
    protected function mapForeignId(?string $id, array $idMap): ?string
    {
        if (empty($id)) {
            return null;
        }

        return $idMap[$id] ?? $id;
    }

    /**
     * @param  array<string, string>  $golonganMap
     */
    protected function resolveSyncedGolonganId(?string $golonganId, ?string $kodeGolongan, array $golonganMap): ?string
    {
        $mappedId = $this->mapForeignId($golonganId, $golonganMap);
        if ($mappedId && Golongan::withTrashed()->whereKey($mappedId)->exists()) {
            return $mappedId;
        }

        if (! empty($kodeGolongan)) {
            return Golongan::withTrashed()->where('kode_golongan', $kodeGolongan)->value('id');
        }

        return null;
    }

    /**
     * @param  array<string, string>  $saleMap
     */
    protected function resolveSyncedSaleId(?string $saleId, ?string $noTransaksi, array $saleMap): ?string
    {
        $mappedId = $this->mapForeignId($saleId, $saleMap);
        if ($mappedId && Sale::withTrashed()->whereKey($mappedId)->exists()) {
            return $mappedId;
        }

        if (! empty($noTransaksi)) {
            return Sale::withTrashed()->where('no_transaksi', $noTransaksi)->value('id');
        }

        return null;
    }

    /**
     * @param  array<string, string>  $purchaseMap
     */
    protected function resolveSyncedPurchaseId(?string $purchaseId, ?string $noFaktur, array $purchaseMap): ?string
    {
        $mappedId = $this->mapForeignId($purchaseId, $purchaseMap);
        if ($mappedId && Purchase::withTrashed()->whereKey($mappedId)->exists()) {
            return $mappedId;
        }

        if (! empty($noFaktur)) {
            return Purchase::withTrashed()->where('no_faktur', $noFaktur)->value('id');
        }

        return null;
    }

    /**
     * @param  array<string, string>  $productMap
     */
    protected function resolveSyncedProductId(?string $productId, ?string $kodeProduk, array $productMap): ?string
    {
        if ($productId && isset($productMap[$productId])) {
            return $productMap[$productId];
        }

        if ($productId && Product::withTrashed()->whereKey($productId)->exists()) {
            return $productId;
        }

        if (! empty($kodeProduk)) {
            return Product::withTrashed()->where('kode_produk', $kodeProduk)->value('id');
        }

        return $productId;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function exportStoreProfilePayload(): ?array
    {
        $profile = StoreProfile::first();
        if (! $profile) {
            return null;
        }

        $data = $profile->toArray();
        $path = (string) ($profile->logo_path ?? '');
        $data['logo_path'] = $path !== '' ? $path : null;
        $data['logo_base64'] = null;

        if ($this->isValidStoreLogoPath($path) && Storage::disk('local')->exists($path)) {
            $bytes = Storage::disk('local')->get($path);
            if (is_string($bytes) && $bytes !== '' && strlen($bytes) <= 2_500_000) {
                $data['logo_base64'] = base64_encode($bytes);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $incoming
     */
    protected function syncIncomingLogoPath(array $incoming, StoreProfile $profile): ?string
    {
        if (! array_key_exists('logo_path', $incoming)) {
            return $profile->logo_path;
        }

        $incomingPath = $incoming['logo_path'];
        if ($incomingPath === null || $incomingPath === '') {
            if ($this->isValidStoreLogoPath((string) $profile->logo_path) && Storage::disk('local')->exists((string) $profile->logo_path)) {
                Storage::disk('local')->delete((string) $profile->logo_path);
            }

            return null;
        }

        if (! is_string($incomingPath) || ! $this->isValidStoreLogoPath($incomingPath)) {
            return $profile->logo_path;
        }

        $encoded = $incoming['logo_base64'] ?? null;
        if (! is_string($encoded) || $encoded === '') {
            return $profile->logo_path;
        }

        $bytes = base64_decode($encoded, true);
        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > 2_500_000) {
            return $profile->logo_path;
        }

        if (@getimagesizefromstring($bytes) === false) {
            return $profile->logo_path;
        }

        if ($profile->logo_path && $profile->logo_path !== $incomingPath && $this->isValidStoreLogoPath($profile->logo_path) && Storage::disk('local')->exists($profile->logo_path)) {
            Storage::disk('local')->delete($profile->logo_path);
        }

        Storage::disk('local')->put($incomingPath, $bytes);

        return $incomingPath;
    }

    protected function isValidStoreLogoPath(string $path): bool
    {
        return (bool) preg_match('/^store-logos\/[A-Za-z0-9_-]+\.(png|jpg|jpeg|webp)$/i', $path);
    }
}
