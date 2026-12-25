<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Admin\SyncIndex;
use App\Models\CashShift;
use App\Models\Dropshipper;
use App\Models\Golongan;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockMovement;
use App\Models\StoreProfile;
use App\Models\User;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\SyncBatchApplier;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SyncTest extends TestCase
{
    use RefreshDatabase;

    protected string $apiToken = 'test-sync-token-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['sync.api_token' => $this->apiToken]);
        config(['sync.server_url' => 'http://127.0.0.1:8080']);
    }

    public function test_sync_ping_succeeds_with_valid_bearer_token(): void
    {
        $response = $this->withToken($this->apiToken)
            ->getJson('/api/sync/ping');

        $response->assertOk()
            ->assertJson([
                'status' => 'ok',
            ])
            ->assertJsonStructure(['status', 'message', 'server_time', 'app_name']);
    }

    public function test_sync_ping_fails_with_invalid_token(): void
    {
        $response = $this->withToken('wrong-token')
            ->getJson('/api/sync/ping');

        $response->assertStatus(401)
            ->assertJson([
                'status' => 'error',
            ]);
    }

    public function test_sync_sales_endpoint_persists_sales_and_items(): void
    {
        $user = User::factory()->create();
        $golongan = Golongan::create(['nama_golongan' => 'Minuman', 'kode_golongan' => '01']);
        $product = Product::create([
            'kode_produk' => 'PRD-001',
            'nama' => 'Teh Botol',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 3000,
            'harga_retail' => 5000,
            'stok' => 50,
        ]);

        $saleId = (string) Str::uuid();
        $itemId = (string) Str::uuid();

        $payload = [
            'sales' => [
                [
                    'id' => $saleId,
                    'no_transaksi' => 'TRX-TEST-001',
                    'kasir_id' => $user->id,
                    'waktu' => now()->toIso8601String(),
                    'total' => 10000,
                    'bayar' => 10000,
                    'kembali' => 0,
                    'items' => [
                        [
                            'id' => $itemId,
                            'product_id' => $product->id,
                            'kode_produk' => 'PRD-001',
                            'nama_produk' => 'Teh Botol',
                            'qty' => 2,
                            'harga_satuan' => 5000,
                            'subtotal' => 10000,
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->withToken($this->apiToken)
            ->postJson('/api/sync/sales', $payload);

        $response->assertOk()
            ->assertJson([
                'status' => 'success',
                'synced_ids' => [$saleId],
            ]);

        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'no_transaksi' => 'TRX-TEST-001',
            'total' => 10000,
        ]);

        $this->assertDatabaseHas('sale_items', [
            'id' => $itemId,
            'sale_id' => $saleId,
            'qty' => 2,
        ]);
    }

    public function test_get_catalog_returns_products(): void
    {
        $golongan = Golongan::create(['nama_golongan' => 'Makanan', 'kode_golongan' => '02']);
        Product::create([
            'kode_produk' => 'PRD-002',
            'nama' => 'Roti Bakar',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 8000,
            'harga_retail' => 15000,
            'stok' => 20,
        ]);

        $response = $this->withToken($this->apiToken)
            ->getJson('/api/sync/catalog');

        $response->assertOk()
            ->assertJson([
                'status' => 'success',
            ])
            ->assertJsonFragment(['kode_produk' => 'PRD-002', 'nama' => 'Roti Bakar']);
    }

    public function test_sync_service_push_sales_marks_sales_synced(): void
    {
        $user = User::factory()->create();
        $golongan = Golongan::create(['nama_golongan' => 'Snack', 'kode_golongan' => '03']);
        $product = Product::create([
            'kode_produk' => 'PRD-003',
            'nama' => 'Keripik',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 2000,
            'harga_retail' => 4000,
            'stok' => 30,
        ]);

        $sale = Sale::create([
            'no_transaksi' => 'TRX-LOCAL-001',
            'kasir_id' => $user->id,
            'total' => 8000,
            'bayar' => 10000,
            'kembali' => 2000,
            'synced_at' => null,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'kode_produk' => 'PRD-003',
            'nama_produk' => 'Keripik',
            'qty' => 2,
            'harga_satuan' => 4000,
            'subtotal' => 8000,
        ]);

        $this->assertNull($sale->fresh()->synced_at);

        Http::fake([
            'http://127.0.0.1:8080/api/sync/sales' => Http::response([
                'status' => 'success',
                'synced_ids' => [$sale->id],
            ], 200),
        ]);

        $service = new SyncService;
        $result = $service->pushSales();

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['count']);
        $this->assertNotNull($sale->fresh()->synced_at);
    }

    public function test_sync_sales_accepts_uuid_shift_and_dropship_and_deducts_stock_once(): void
    {
        $user = User::factory()->create();
        $golongan = Golongan::create(['nama_golongan' => 'Minuman', 'kode_golongan' => '01']);
        $product = Product::create([
            'kode_produk' => 'PRD-UUID-1',
            'nama' => 'Kopi Susu',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 4000,
            'harga_retail' => 8000,
            'stok_etalase' => 15,
            'stok_gudang' => 5,
            'stok' => 20,
        ]);

        $shift = CashShift::create([
            'user_id' => $user->id,
            'nama_petugas' => 'Kasir Test',
            'waktu_buka' => now(),
            'saldo_awal' => 100000,
            'saldo_akhir_sistem' => 100000,
            'status' => 'open',
        ]);

        $dropshipper = Dropshipper::create([
            'kode_dropshipper' => 'DRP-SYNC-1',
            'nama' => 'Reseller Sync',
            'telepon' => '08123456789',
            'diskon_khusus' => 0,
            'status_aktif' => true,
        ]);

        $saleId = (string) Str::uuid();
        $itemId = (string) Str::uuid();

        $payload = [
            'sales' => [
                [
                    'id' => $saleId,
                    'no_transaksi' => 'TRX-SYNC-UUID',
                    'kasir_id' => $user->id,
                    'cash_shift_id' => $shift->id,
                    'waktu' => now()->toIso8601String(),
                    'total' => 24000,
                    'bayar' => 24000,
                    'kembali' => 0,
                    'metode_pembayaran' => 'qris',
                    'status_pembayaran' => 'lunas',
                    'is_dropship' => true,
                    'dropshipper_id' => $dropshipper->id,
                    'dropship_penerima_nama' => 'Penerima Sync',
                    'items' => [
                        [
                            'id' => $itemId,
                            'product_id' => $product->id,
                            'kode_produk' => 'PRD-UUID-1',
                            'nama_produk' => 'Kopi Susu',
                            'qty' => 3,
                            'harga_satuan' => 8000,
                            'subtotal' => 24000,
                        ],
                    ],
                ],
            ],
        ];

        $this->withToken($this->apiToken)->postJson('/api/sync/sales', $payload)->assertOk();

        $product->refresh();
        $this->assertEquals(17, $product->stok);
        $this->assertEquals(12, $product->stok_etalase);
        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'cash_shift_id' => $shift->id,
            'dropshipper_id' => $dropshipper->id,
            'metode_pembayaran' => 'qris',
            'is_dropship' => 1,
        ]);
        $this->assertEquals(1, StockMovement::where('referensi_id', $saleId)->count());

        // Re-sending the same sale must be idempotent and NOT deduct stock twice
        $this->withToken($this->apiToken)->postJson('/api/sync/sales', $payload)->assertOk();
        $this->assertEquals(17, $product->fresh()->stok);
        $this->assertEquals(1, StockMovement::where('referensi_id', $saleId)->count());
    }

    public function test_sync_batch_and_catalog_cover_new_modules(): void
    {
        $user = User::factory()->create();
        $jabatanId = (string) Str::uuid();
        $empId = (string) Str::uuid();
        $custId = (string) Str::uuid();
        $supId = (string) Str::uuid();
        $payrollId = (string) Str::uuid();
        $expenseId = (string) Str::uuid();

        $batchPayload = [
            'jabatans' => [[
                'id' => $jabatanId,
                'kode_jabatan' => 'JBT-S1',
                'nama_jabatan' => 'Kasir',
                'gaji_pokok_default' => 2000000,
                'tunjangan_default' => 100000,
            ]],
            'employees' => [[
                'id' => $empId,
                'kode_karyawan' => 'EMP-S1',
                'jabatan_id' => $jabatanId,
                'user_id' => $user->id,
                'nama' => 'Siti Sync',
                'gaji_pokok' => 2000000,
                'tunjangan' => 100000,
                'status_aktif' => true,
            ]],
            'customers' => [[
                'id' => $custId,
                'kode_member' => 'MBR-S1',
                'nama' => 'Pelanggan Sync',
                'poin' => 50,
                'limit_kredit' => 500000,
                'piutang_berjalan' => 0,
            ]],
            'suppliers' => [[
                'id' => $supId,
                'nama' => 'Supplier Sync',
            ]],
            'payrolls' => [[
                'id' => $payrollId,
                'no_slip' => 'SLIP-202611-0001',
                'employee_id' => $empId,
                'user_id' => $user->id,
                'periode_bulan' => '2026-11',
                'gaji_pokok' => 2000000,
                'total_diterima' => 2100000,
                'status' => 'draft',
            ]],
            'pengeluarans' => [[
                'id' => $expenseId,
                'no_referensi' => 'KSB-S1',
                'kategori' => 'kasbon',
                'nama_karyawan' => 'Siti Sync',
                'employee_id' => $empId,
                'payroll_id' => $payrollId,
                'nominal' => 50000,
                'keterangan' => 'Kasbon sync',
                'user_id' => $user->id,
                'waktu' => now()->toIso8601String(),
            ]],
        ];

        $this->withToken($this->apiToken)
            ->postJson('/api/sync/batch', $batchPayload)
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('employees', ['id' => $empId, 'nama' => 'Siti Sync']);
        $this->assertDatabaseHas('customers', ['id' => $custId, 'poin' => 50]);
        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'no_slip' => 'SLIP-202611-0001']);
        $this->assertDatabaseHas('pengeluarans', ['id' => $expenseId, 'payroll_id' => $payrollId]);

        $this->withToken($this->apiToken)
            ->getJson('/api/sync/catalog')
            ->assertOk()
            ->assertJsonStructure(['golongans', 'products', 'customers', 'dropshippers', 'suppliers', 'jabatans', 'employees'])
            ->assertJsonFragment(['kode_member' => 'MBR-S1'])
            ->assertJsonFragment(['kode_karyawan' => 'EMP-S1']);
    }

    public function test_pull_catalog_does_not_overwrite_stock_when_unsynced_sales_exist(): void
    {
        $user = User::factory()->create();
        $golongan = Golongan::create(['nama_golongan' => 'Snack', 'kode_golongan' => '03']);
        $product = Product::create([
            'kode_produk' => 'PRD-LOCK-1',
            'nama' => 'Wafer',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 2000,
            'harga_retail' => 4000,
            'stok_etalase' => 8,
            'stok_gudang' => 0,
            'stok' => 8,
        ]);

        $sale = Sale::create([
            'no_transaksi' => 'TRX-PENDING-1',
            'kasir_id' => $user->id,
            'waktu' => now(),
            'total' => 8000,
            'bayar' => 8000,
            'kembali' => 0,
            'synced_at' => null,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'kode_produk' => 'PRD-LOCK-1',
            'nama_produk' => 'Wafer',
            'qty' => 2,
            'harga_satuan' => 4000,
            'subtotal' => 8000,
        ]);

        Http::fake([
            'http://127.0.0.1:8080/api/sync/catalog' => Http::response([
                'status' => 'success',
                'golongans' => [],
                'products' => [[
                    'id' => $product->id,
                    'kode_produk' => 'PRD-LOCK-1',
                    'nama' => 'Wafer',
                    'golongan_id' => $golongan->id,
                    'satuan' => 'pcs',
                    'harga_beli' => 2200,
                    'harga_retail' => 4500,
                    'min_qty_grosir_1' => 5,
                    'stok_etalase' => 10,
                    'stok_gudang' => 0,
                    'stok' => 10,
                ]],
            ], 200),
        ]);

        $result = (new SyncService)->pullCatalog();

        $this->assertTrue($result['success']);
        $product->refresh();
        $this->assertEquals(4500.0, (float) $product->harga_retail);
        $this->assertEquals(5, $product->min_qty_grosir_1);
        $this->assertEquals(8, $product->stok);
    }

    public function test_admin_can_access_sync_ui_and_kasir_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $kasir = User::factory()->create(['role' => UserRole::Kasir]);

        $this->actingAs($admin)->get(route('admin.sinkronisasi.index'))->assertOk()->assertSee('Sinkronisasi Data & Server');
        $this->actingAs($kasir)->get(route('admin.sinkronisasi.index'))->assertForbidden();

        Http::fake([
            'http://127.0.0.1:8080/api/sync/ping' => Http::response([
                'status' => 'ok',
                'message' => 'MaPOS Sync Server is online.',
                'server_time' => now()->toIso8601String(),
            ], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('testConnection')
            ->assertSet('serverOnline', true);
    }

    public function test_admin_can_create_and_download_sqlite_backup_snapshot(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $tempDb = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mapos-test-src-'.uniqid().'.sqlite';
        $pdo = new \PDO('sqlite:'.$tempDb);
        $pdo->exec('CREATE TABLE sample (id INTEGER PRIMARY KEY, name TEXT); INSERT INTO sample (name) VALUES ("ok");');
        $pdo = null;

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => $tempDb]);

        $component = Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('createLocalBackup');

        $backupFiles = glob(storage_path('app/backups/mapos-backup-*.sqlite'));
        $this->assertNotEmpty($backupFiles);

        $latest = basename(end($backupFiles));
        $component->call('downloadSavedBackup', $latest)->assertFileDownloaded($latest);
        $component->call('deleteBackup', $latest);

        $this->assertFileDoesNotExist(storage_path('app/backups/'.$latest));
        @unlink($tempDb);
    }

    public function test_sync_batch_syncs_products_and_sales_before_sale_payments_and_returns(): void
    {
        $user = User::factory()->create(['email' => 'kasir.batch@mapos.test']);
        $golonganId = (string) Str::uuid();
        $productId = (string) Str::uuid();
        $customerId = (string) Str::uuid();
        $shiftId = (string) Str::uuid();
        $saleId = (string) Str::uuid();
        $saleItemId = (string) Str::uuid();
        $paymentId = (string) Str::uuid();
        $returnId = (string) Str::uuid();
        $returnItemId = (string) Str::uuid();

        $payload = [
            'golongans' => [[
                'id' => $golonganId,
                'kode_golongan' => '99',
                'nama_golongan' => 'Batch Kategori',
            ]],
            'products' => [[
                'id' => $productId,
                'kode_produk' => 'PRD-BATCH-1',
                'nama' => 'Produk Baru Desktop',
                'golongan_id' => $golonganId,
                'satuan' => 'pcs',
                'harga_beli' => 5000,
                'harga_retail' => 10000,
                'stok_etalase' => 18,
                'stok_gudang' => 0,
                'stok' => 18,
            ]],
            'customers' => [[
                'id' => $customerId,
                'kode_member' => 'MBR-B1',
                'nama' => 'Member Batch',
                'poin' => 0,
                'limit_kredit' => 500000,
                'piutang_berjalan' => 0,
            ]],
            'cash_shifts' => [[
                'id' => $shiftId,
                'user_id' => $user->id,
                'nama_petugas' => 'Kasir Batch',
                'waktu_buka' => now()->toIso8601String(),
                'saldo_awal' => 100000,
                'saldo_akhir_sistem' => 100000,
                'status' => 'open',
            ]],
            'sales' => [[
                'id' => $saleId,
                'no_transaksi' => 'TRX-BATCH-1',
                'kasir_id' => $user->id,
                'cash_shift_id' => $shiftId,
                'customer_id' => $customerId,
                'waktu' => now()->toIso8601String(),
                'total' => 20000,
                'bayar' => 10000,
                'kembali' => 0,
                'metode_pembayaran' => 'tempo',
                'status_pembayaran' => 'piutang',
                'sisa_piutang' => 10000,
                'items' => [[
                    'id' => $saleItemId,
                    'product_id' => $productId,
                    'kode_produk' => 'PRD-BATCH-1',
                    'nama_produk' => 'Produk Baru Desktop',
                    'qty' => 2,
                    'harga_satuan' => 10000,
                    'subtotal' => 20000,
                ]],
            ]],
            'sale_payments' => [[
                'id' => $paymentId,
                'sale_id' => $saleId,
                'customer_id' => $customerId,
                'user_id' => $user->id,
                'jumlah' => 10000,
                'metode' => 'cash',
                'waktu' => now()->toIso8601String(),
            ]],
            'sale_returns' => [[
                'id' => $returnId,
                'no_retur' => 'RTR-BATCH-1',
                'sale_id' => $saleId,
                'user_id' => $user->id,
                'cash_shift_id' => $shiftId,
                'metode_refund' => 'cash',
                'total_refund' => 10000,
                'waktu' => now()->toIso8601String(),
                'items' => [[
                    'id' => $returnItemId,
                    'sale_item_id' => $saleItemId,
                    'product_id' => $productId,
                    'nama_produk' => 'Produk Baru Desktop',
                    'qty' => 1,
                    'harga_satuan' => 10000,
                    'subtotal' => 10000,
                ]],
            ]],
        ];

        $this->withToken($this->apiToken)
            ->postJson('/api/sync/batch', $payload)
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'synced_sale_ids' => [$saleId],
            ]);

        $this->assertDatabaseHas('products', ['id' => $productId, 'stok' => 18]);
        $this->assertDatabaseHas('sales', ['id' => $saleId, 'cash_shift_id' => $shiftId, 'customer_id' => $customerId]);
        $this->assertDatabaseHas('sale_payments', ['id' => $paymentId, 'sale_id' => $saleId]);
        $this->assertDatabaseHas('sale_returns', ['id' => $returnId, 'sale_id' => $saleId]);
        $this->assertEquals(1, SaleReturnItem::where('sale_return_id', $returnId)->count());
    }

    public function test_pull_catalog_maps_employee_user_id_by_email(): void
    {
        $user = User::factory()->create(['email' => 'choerul@mapos.test']);
        $jabatanId = (string) Str::uuid();
        $empId = (string) Str::uuid();

        Http::fake([
            'http://127.0.0.1:8080/api/sync/catalog' => Http::response([
                'status' => 'success',
                'golongans' => [],
                'products' => [],
                'jabatans' => [[
                    'id' => $jabatanId,
                    'kode_jabatan' => 'JBT-MAP',
                    'nama_jabatan' => 'Kasir',
                    'gaji_pokok_default' => 2000000,
                    'tunjangan_default' => 0,
                ]],
                'employees' => [[
                    'id' => $empId,
                    'kode_karyawan' => 'EMP-MAP',
                    'jabatan_id' => $jabatanId,
                    'user_id' => 999,
                    'user' => ['id' => 999, 'email' => 'choerul@mapos.test'],
                    'nama' => 'Choerul',
                    'gaji_pokok' => 2000000,
                    'tunjangan' => 0,
                    'status_aktif' => true,
                ]],
            ], 200),
        ]);

        $res = (new SyncService)->pullCatalog();

        $this->assertTrue($res['success']);
        $this->assertDatabaseHas('employees', [
            'id' => $empId,
            'user_id' => $user->id,
        ]);
    }

    public function test_admin_can_configure_encrypted_sync_settings_in_ui_and_document_numbers_scope_by_branch(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        // Rejects wrong password, public http:// URL, and changing URL without re-entering token
        Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('openSyncConfig')
            ->set('syncServerUrl', 'http://pos.example.com')
            ->set('syncBranchId', 'cab2')
            ->set('syncBranchName', 'Cabang Dua')
            ->set('syncApiToken', 'secret-branch-token')
            ->set('adminPassword', 'wrong-password')
            ->call('saveSyncConfig')
            ->assertHasErrors(['adminPassword']);

        Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('openSyncConfig')
            ->set('syncServerUrl', 'http://pos.example.com')
            ->set('syncBranchId', 'cab2')
            ->set('syncBranchName', 'Cabang Dua')
            ->set('syncApiToken', 'secret-branch-token')
            ->set('adminPassword', 'password')
            ->call('saveSyncConfig')
            ->assertHasErrors(['syncServerUrl']);

        Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('openSyncConfig')
            ->set('syncServerUrl', 'https://pos.example.com')
            ->set('syncBranchId', 'cab2')
            ->set('syncBranchName', 'Cabang Dua')
            ->set('syncApiToken', '')
            ->set('adminPassword', 'password')
            ->call('saveSyncConfig')
            ->assertHasErrors(['syncApiToken']);

        // Changing port on same local host without custom token succeeds without re-entering default token
        Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('openSyncConfig')
            ->set('syncServerUrl', 'http://127.0.0.1:8000')
            ->set('syncBranchId', 'branch-utama')
            ->set('syncBranchName', 'Cabang Utama')
            ->set('syncApiToken', '')
            ->set('adminPassword', 'password')
            ->call('saveSyncConfig')
            ->assertHasNoErrors()
            ->assertSet('showSyncConfigModal', false);

        // Reset back for HTTPS test
        StoreProfile::getProfile()->update(['sync_server_url' => null]);

        // Valid HTTPS save stores encrypted token and updates SyncService + branch doc prefixes
        Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('openSyncConfig')
            ->set('syncServerUrl', 'https://pos.example.com')
            ->set('syncBranchId', 'cab2')
            ->set('syncBranchName', 'Cabang Dua')
            ->set('syncApiToken', 'secret-branch-token')
            ->set('adminPassword', 'password')
            ->call('saveSyncConfig')
            ->assertHasNoErrors()
            ->assertSet('showSyncConfigModal', false)
            ->assertSet('syncApiToken', '');

        $profile = StoreProfile::getProfile();
        $this->assertArrayNotHasKey('sync_api_token', $profile->toArray());
        $this->assertArrayNotHasKey('sync_server_url', $profile->toArray());

        Http::fake([
            'https://pos.example.com/api/sync/ping' => Http::response([
                'status' => 'ok',
                'message' => 'Online',
                'server_time' => now()->toIso8601String(),
            ], 200),
        ]);

        $ping = (new SyncService)->ping();
        $this->assertTrue($ping['success']);
        Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'Bearer secret-branch-token'));

        $trx = app(SaleService::class)->generateTransactionNumber();
        $rtj = app(ReturnService::class)->generateSaleReturnNumber();
        $this->assertStringStartsWith('TRX-CAB2-', $trx);
        $this->assertStringStartsWith('RTJ-CAB2-', $rtj);
    }

    public function test_sync_batch_matches_existing_records_by_unique_keys_and_remaps_foreign_keys(): void
    {
        $user = User::factory()->create();
        $serverGolongan = Golongan::create(['kode_golongan' => '01', 'nama_golongan' => 'Server Golongan']);
        $serverProduct = Product::create([
            'kode_produk' => 'PRD-SYNC-01',
            'nama' => 'Produk Server Lama',
            'golongan_id' => $serverGolongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 3000,
            'harga_retail' => 5000,
            'stok' => 10,
        ]);

        $clientGolonganId = (string) Str::uuid();
        $clientProductId = (string) Str::uuid();
        $clientSaleId = (string) Str::uuid();
        $clientItemId = (string) Str::uuid();

        $response = $this->withToken($this->apiToken)
            ->postJson('/api/sync/batch', [
                'golongans' => [[
                    'id' => $clientGolonganId,
                    'kode_golongan' => '01',
                    'nama_golongan' => 'Alat Tulis/Station',
                ]],
                'products' => [[
                    'id' => $clientProductId,
                    'kode_produk' => 'PRD-SYNC-01',
                    'nama' => 'Produk Desktop Baru',
                    'golongan_id' => $clientGolonganId,
                    'satuan' => 'pcs',
                    'harga_beli' => 3500,
                    'harga_retail' => 6000,
                    'stok_etalase' => 5,
                    'stok_gudang' => 10,
                    'stok' => 15,
                    'min_stok' => 2,
                ]],
                'sales' => [[
                    'id' => $clientSaleId,
                    'no_transaksi' => 'TRX-SYNC-NATURAL-01',
                    'waktu' => now()->toIso8601String(),
                    'total' => 12000,
                    'bayar' => 12000,
                    'kembali' => 0,
                    'items' => [[
                        'id' => $clientItemId,
                        'product_id' => $clientProductId,
                        'kode_produk' => 'PRD-SYNC-01',
                        'nama_produk' => 'Produk Desktop Baru',
                        'qty' => 2,
                        'harga_satuan' => 6000,
                        'subtotal' => 12000,
                    ]],
                ]],
            ]);

        $response->assertOk()->assertJson([
            'status' => 'success',
            'synced_sale_ids' => [$clientSaleId],
        ]);

        $this->assertDatabaseHas('golongans', [
            'id' => $serverGolongan->id,
            'kode_golongan' => '01',
            'nama_golongan' => 'Alat Tulis/Station',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $serverProduct->id,
            'kode_produk' => 'PRD-SYNC-01',
            'golongan_id' => $serverGolongan->id,
            'nama' => 'Produk Desktop Baru',
        ]);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $clientSaleId,
            'product_id' => $serverProduct->id,
            'qty' => 2,
        ]);
    }

    public function test_pull_catalog_matches_existing_records_by_unique_keys_without_constraint_error(): void
    {
        $localGolongan = Golongan::create(['kode_golongan' => '01', 'nama_golongan' => 'Lokal 01']);
        $localProduct = Product::create([
            'kode_produk' => 'PRD-PULL-01',
            'nama' => 'Produk Lokal',
            'golongan_id' => $localGolongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 1000,
            'harga_retail' => 2000,
            'stok' => 5,
        ]);

        $serverGolonganId = (string) Str::uuid();
        $serverExistingProductId = (string) Str::uuid();
        $serverNewProductId = (string) Str::uuid();

        Http::fake([
            'http://127.0.0.1:8080/api/sync/catalog*' => Http::response([
                'status' => 'success',
                'golongans' => [[
                    'id' => $serverGolonganId,
                    'kode_golongan' => '01',
                    'nama_golongan' => 'Alat Tulis/Station',
                ]],
                'products' => [
                    [
                        'id' => $serverExistingProductId,
                        'kode_produk' => 'PRD-PULL-01',
                        'nama' => 'Produk Server Update',
                        'golongan_id' => $serverGolonganId,
                        'satuan' => 'pcs',
                        'harga_beli' => 1500,
                        'harga_retail' => 2500,
                        'stok_etalase' => 3,
                        'stok_gudang' => 7,
                        'stok' => 10,
                        'min_stok' => 2,
                    ],
                    [
                        'id' => $serverNewProductId,
                        'kode_produk' => 'PRD-PULL-02',
                        'nama' => 'Produk Server Baru',
                        'golongan_id' => $serverGolonganId,
                        'satuan' => 'pcs',
                        'harga_beli' => 4000,
                        'harga_retail' => 6000,
                        'stok_etalase' => 4,
                        'stok_gudang' => 6,
                        'stok' => 10,
                        'min_stok' => 1,
                    ],
                ],
                'customers' => [],
                'dropshippers' => [],
                'suppliers' => [],
                'jabatans' => [],
                'employees' => [],
            ], 200),
        ]);

        $result = (new SyncService)->pullCatalog();

        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(2, $result['count']);
        $this->assertDatabaseHas('golongans', [
            'id' => $localGolongan->id,
            'kode_golongan' => '01',
            'nama_golongan' => 'Alat Tulis/Station',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $localProduct->id,
            'kode_produk' => 'PRD-PULL-01',
            'nama' => 'Produk Server Update',
            'golongan_id' => $localGolongan->id,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $serverNewProductId,
            'kode_produk' => 'PRD-PULL-02',
            'golongan_id' => $localGolongan->id,
        ]);
    }

    public function test_pull_catalog_syncs_server_sales_returns_and_shifts_without_double_deducting_stock(): void
    {
        config([
            'sync.server_url' => 'http://server.test',
            'sync.api_token' => 'test-sync-token',
        ]);

        $kasir = User::factory()->create([
            'email' => 'kasir-web@example.com',
            'role' => 'kasir',
        ]);

        $golongan = Golongan::create([
            'kode_golongan' => 'G-SYNC-1',
            'nama_golongan' => 'ATK',
        ]);

        $product = Product::create([
            'kode_produk' => 'PRD-WEB-01',
            'nama' => 'Pulpen Hitam',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 2000,
            'harga_retail' => 4000,
            'diskon' => 0,
            'stok_etalase' => 8,
            'stok_gudang' => 0,
            'stok' => 8,
            'min_stok' => 1,
        ]);

        $shift = CashShift::create([
            'user_id' => $kasir->id,
            'nama_petugas' => $kasir->name,
            'waktu_buka' => now()->subHours(2),
            'saldo_awal' => 100000,
            'saldo_akhir_sistem' => 108000,
            'selisih' => 0,
            'status' => 'open',
        ]);

        $sale = Sale::create([
            'no_transaksi' => 'TRX-WEB-LIVE',
            'kasir_id' => $kasir->id,
            'cash_shift_id' => $shift->id,
            'waktu' => now()->subHour(),
            'total' => 8000,
            'bayar' => 10000,
            'kembali' => 2000,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'lunas',
            'sisa_piutang' => 0,
            'poin_didapat' => 0,
            'poin_dipakai' => 0,
            'potongan_poin' => 0,
            'is_dropship' => false,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'kode_produk' => $product->kode_produk,
            'nama_produk' => $product->nama,
            'qty' => 2,
            'harga_satuan' => 4000,
            'subtotal' => 8000,
        ]);

        $return = SaleReturn::create([
            'no_retur' => 'RET-WEB-LIVE',
            'sale_id' => $sale->id,
            'user_id' => $kasir->id,
            'cash_shift_id' => $shift->id,
            'metode_refund' => 'tunai',
            'total_refund' => 4000,
            'alasan' => 'Rusak',
            'waktu' => now()->subMinutes(15),
        ]);

        $response = $this->withToken('test-sync-token')->getJson('/api/sync/catalog');

        $response->assertOk()
            ->assertJsonFragment(['no_transaksi' => 'TRX-WEB-LIVE'])
            ->assertJsonFragment(['no_retur' => 'RET-WEB-LIVE']);

        $serverPayload = $response->json();

        // Simulate empty desktop database before pulling from server
        $return->forceDelete();
        SaleItem::where('sale_id', $sale->id)->delete();
        $sale->forceDelete();
        $shift->forceDelete();
        $product->forceDelete();
        $golongan->forceDelete();

        Http::fake([
            'http://server.test/api/sync/catalog*' => Http::response($serverPayload, 200),
        ]);

        $result = (new SyncService)->pullCatalog();

        $this->assertTrue($result['success']);
        $this->assertDatabaseHas('products', [
            'kode_produk' => 'PRD-WEB-01',
            'stok' => 8,
        ]);
        $this->assertDatabaseHas('cash_shifts', [
            'id' => $shift->id,
            'user_id' => $kasir->id,
        ]);
        $this->assertDatabaseHas('sales', [
            'no_transaksi' => 'TRX-WEB-LIVE',
            'kasir_id' => $kasir->id,
            'cash_shift_id' => $shift->id,
        ]);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'qty' => 2,
        ]);
        $this->assertDatabaseHas('sale_returns', [
            'no_retur' => 'RET-WEB-LIVE',
            'sale_id' => $sale->id,
        ]);

        $pulledSale = Sale::where('no_transaksi', 'TRX-WEB-LIVE')->first();
        $this->assertNotNull($pulledSale?->synced_at);
    }

    public function test_sync_batch_does_not_overwrite_newer_server_product_with_older_client_snapshot(): void
    {
        config(['sync.api_token' => 'test-sync-token']);

        $kasir = User::factory()->create([
            'email' => 'kasir@example.com',
            'role' => 'kasir',
        ]);

        $golongan = Golongan::create([
            'kode_golongan' => '01',
            'nama_golongan' => 'Alat Tulis',
        ]);

        $product = Product::create([
            'kode_produk' => 'PRD-01',
            'nama' => 'Harga Terbaru 8 Des',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 4000,
            'harga_retail' => 9000,
            'diskon' => 0,
            'stok_etalase' => 8,
            'stok_gudang' => 0,
            'stok' => 8,
            'min_stok' => 1,
        ]);
        $product->forceFill(['updated_at' => now()])->saveQuietly();

        $oldTs = now()->subDays(5)->toIso8601String();
        $clientGolonganId = (string) Str::uuid();
        $clientProductId = (string) Str::uuid();
        $clientSaleId = (string) Str::uuid();

        $response = $this->withToken('test-sync-token')->postJson('/api/sync/batch', [
            'golongans' => [[
                'id' => $clientGolonganId,
                'kode_golongan' => '01',
                'nama_golongan' => 'Alat Tulis Lama',
                'created_at' => $oldTs,
                'updated_at' => $oldTs,
            ]],
            'products' => [[
                'id' => $clientProductId,
                'kode_produk' => 'PRD-01',
                'nama' => 'Harga Lama 3 Des',
                'golongan_id' => $clientGolonganId,
                'satuan' => 'pcs',
                'harga_beli' => 3000,
                'harga_retail' => 5000,
                'diskon' => 0,
                'stok_etalase' => 20,
                'stok_gudang' => 0,
                'stok' => 20,
                'min_stok' => 1,
                'created_at' => $oldTs,
                'updated_at' => $oldTs,
            ]],
            'sales' => [[
                'id' => $clientSaleId,
                'no_transaksi' => 'TRX-OLD-3DES',
                'kasir_id' => 999,
                'kasir_email' => 'kasir@example.com',
                'waktu' => $oldTs,
                'total' => 5000,
                'bayar' => 5000,
                'kembali' => 0,
                'metode_pembayaran' => 'tunai',
                'status_pembayaran' => 'lunas',
                'sisa_piutang' => 0,
                'poin_didapat' => 0,
                'poin_dipakai' => 0,
                'potongan_poin' => 0,
                'is_dropship' => false,
                'created_at' => $oldTs,
                'updated_at' => $oldTs,
                'items' => [[
                    'id' => (string) Str::uuid(),
                    'product_id' => $clientProductId,
                    'kode_produk' => 'PRD-01',
                    'nama_produk' => 'Harga Lama 3 Des',
                    'qty' => 1,
                    'harga_satuan' => 5000,
                    'subtotal' => 5000,
                ]],
            ]],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'nama' => 'Harga Terbaru 8 Des',
            'harga_retail' => 9000,
            'stok' => 7,
        ]);

        $this->assertDatabaseHas('sales', [
            'no_transaksi' => 'TRX-OLD-3DES',
            'kasir_id' => $kasir->id,
        ]);

        $this->assertDatabaseHas('sale_items', [
            'product_id' => $product->id,
            'qty' => 1,
        ]);
    }

    public function test_sync_config_allows_changing_port_on_same_host_with_saved_custom_token(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        StoreProfile::getProfile()->update([
            'sync_server_url' => 'http://127.0.0.1:8080',
            'sync_api_token' => 'custom-secret-token',
        ]);

        Livewire::actingAs($admin)
            ->test(SyncIndex::class)
            ->call('openSyncConfig')
            ->set('syncServerUrl', 'http://127.0.0.1:8000')
            ->set('syncApiToken', '')
            ->set('adminPassword', 'password')
            ->call('saveSyncConfig')
            ->assertHasNoErrors()
            ->assertSet('showSyncConfigModal', false);

        $resolved = StoreProfile::resolveSyncConfig();
        $this->assertSame('http://127.0.0.1:8000', $resolved['server_url']);
        $this->assertSame('custom-secret-token', $resolved['api_token']);
    }

    public function test_sync_batch_propagates_soft_deletes_and_handles_sale_return_fk_safely(): void
    {
        config(['sync.api_token' => 'test-sync-token']);

        $kasir = User::factory()->create(['email' => 'kasir-retur@example.com', 'role' => UserRole::Kasir]);
        $golongan = Golongan::create(['kode_golongan' => '01', 'nama_golongan' => 'Umum']);
        $product = Product::create([
            'kode_produk' => 'PRD-DEL-01',
            'nama' => 'Produk Dihapus',
            'golongan_id' => $golongan->id,
            'satuan' => 'pcs',
            'harga_beli' => 1000,
            'harga_retail' => 2000,
            'stok_etalase' => 5,
            'stok_gudang' => 0,
            'stok' => 5,
            'min_stok' => 1,
        ]);

        $serverSale = Sale::create([
            'no_transaksi' => 'TRX-MATCH-BY-NO',
            'kasir_id' => $kasir->id,
            'waktu' => now(),
            'total' => 2000,
            'bayar' => 2000,
            'kembali' => 0,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'lunas',
            'synced_at' => now(),
        ]);

        $serverSaleItem = SaleItem::create([
            'sale_id' => $serverSale->id,
            'product_id' => $product->id,
            'kode_produk' => $product->kode_produk,
            'nama_produk' => $product->nama,
            'qty' => 1,
            'harga_satuan' => 2000,
            'subtotal' => 2000,
        ]);

        $deletedTs = now()->addMinute()->toIso8601String();
        $remappedReturnId = (string) Str::uuid();
        $orphanReturnId = (string) Str::uuid();

        $response = $this->withToken('test-sync-token')->postJson('/api/sync/batch', [
            'golongans' => [[
                'id' => $golongan->id,
                'kode_golongan' => '01',
                'nama_golongan' => 'Umum',
                'updated_at' => $deletedTs,
            ]],
            'products' => [[
                'id' => $product->id,
                'kode_produk' => 'PRD-DEL-01',
                'nama' => 'Produk Dihapus',
                'golongan_id' => $golongan->id,
                'satuan' => 'pcs',
                'harga_beli' => 1000,
                'harga_retail' => 2000,
                'stok_etalase' => 5,
                'stok_gudang' => 0,
                'stok' => 5,
                'min_stok' => 1,
                'updated_at' => $deletedTs,
                'deleted_at' => $deletedTs,
            ]],
            'sale_returns' => [
                [
                    'id' => $orphanReturnId,
                    'no_retur' => 'RTJ-ORPHAN-01',
                    'sale_id' => (string) Str::uuid(),
                    'user_id' => $kasir->id,
                    'user' => ['email' => $kasir->email],
                    'metode_refund' => 'tunai',
                    'total_refund' => 2000,
                    'waktu' => now()->toIso8601String(),
                    'items' => [],
                ],
                [
                    'id' => $remappedReturnId,
                    'no_retur' => 'RTJ-VALID-01',
                    'sale_id' => (string) Str::uuid(),
                    'sale' => ['no_transaksi' => 'TRX-MATCH-BY-NO'],
                    'user_id' => $kasir->id,
                    'user' => ['email' => $kasir->email],
                    'metode_refund' => 'tunai',
                    'total_refund' => 2000,
                    'waktu' => now()->toIso8601String(),
                    'items' => [[
                        'id' => (string) Str::uuid(),
                        'sale_item_id' => (string) Str::uuid(),
                        'product_id' => (string) Str::uuid(),
                        'kode_produk' => 'PRD-DEL-01',
                        'nama_produk' => 'Produk Dihapus',
                        'qty' => 1,
                        'harga_satuan' => 2000,
                        'subtotal' => 2000,
                    ]],
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('sale_returns', ['id' => $orphanReturnId]);
        $this->assertDatabaseHas('sale_returns', [
            'id' => $remappedReturnId,
            'sale_id' => $serverSale->id,
        ]);
        $this->assertDatabaseHas('sale_return_items', [
            'sale_return_id' => $remappedReturnId,
            'sale_item_id' => $serverSaleItem->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_sync_service_blocks_self_loopback_on_web_server(): void
    {
        config([
            'nativephp-internal.running' => false,
            'sync.server_url' => 'http://127.0.0.1:8000',
        ]);

        Http::fake();

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Livewire::actingAs($admin)
            ->withHeaders(['Host' => '127.0.0.1:8000'])
            ->test(SyncIndex::class)
            ->call('testConnection')
            ->assertSet('serverOnline', false)
            ->assertSee('Server Pusat');

        Http::assertNothingSent();
    }

    public function test_mapos_sync_command_fails_cleanly_when_offline(): void
    {
        config([
            'nativephp-internal.running' => true,
            'sync.server_url' => 'http://127.0.0.1:8000',
            'sync.api_token' => 'test-sync-token',
        ]);

        Http::fake([
            'http://127.0.0.1:8000/api/sync/ping' => Http::response(['status' => 'error'], 503),
        ]);

        $this->artisan('mapos:sync')->assertExitCode(1);
    }

    public function test_mapos_sync_command_runs_full_sync_when_online(): void
    {
        config([
            'nativephp-internal.running' => true,
            'sync.server_url' => 'http://127.0.0.1:8000',
            'sync.api_token' => 'test-sync-token',
        ]);

        Http::fake([
            'http://127.0.0.1:8000/api/sync/ping' => Http::response(['status' => 'ok', 'server_time' => now()->toIso8601String()], 200),
            'http://127.0.0.1:8000/api/sync/batch' => Http::response(['status' => 'success', 'counts' => [], 'synced_sale_ids' => []], 200),
            'http://127.0.0.1:8000/api/sync/catalog*' => Http::response(['status' => 'success', 'products' => []], 200),
        ]);

        $this->artisan('mapos:sync')->assertExitCode(0);
    }

    public function test_user_password_hash_syncs_without_double_hashing_when_newer(): void
    {
        config(['sync.api_token' => 'test-sync-token']);

        $user = User::factory()->create([
            'email' => 'kasir-pw@mapos.com',
            'role' => UserRole::Kasir,
            'password' => Hash::make('old-password'),
            'updated_at' => now()->subHour(),
        ]);

        $newHash = Hash::make('new-password-123');

        $catalogResponse = $this->withHeaders([
            'Authorization' => 'Bearer test-sync-token',
        ])->getJson('/api/sync/catalog');

        $catalogResponse->assertOk();
        $exported = collect($catalogResponse->json('users'))->firstWhere('email', 'kasir-pw@mapos.com');
        $this->assertNotNull($exported);
        $this->assertTrue(Hash::check('old-password', $exported['password']));

        $this->withHeaders([
            'Authorization' => 'Bearer test-sync-token',
        ])->postJson('/api/sync/batch', [
            'users' => [[
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'kasir',
                'password' => $newHash,
                'updated_at' => now()->toIso8601String(),
            ]],
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password-123', $user->refresh()->password));

        $olderHash = Hash::make('stale-password');
        $this->withHeaders([
            'Authorization' => 'Bearer test-sync-token',
        ])->postJson('/api/sync/batch', [
            'users' => [[
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'kasir',
                'password' => $olderHash,
                'updated_at' => now()->subHours(2)->toIso8601String(),
            ]],
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password-123', $user->refresh()->password));
    }

    public function test_store_logo_syncs_and_clears_across_devices(): void
    {
        Storage::fake('local');
        config(['sync.api_token' => 'test-sync-token']);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $logoPath = 'store-logos/sync-test-logo.png';
        Storage::disk('local')->put($logoPath, $pngBytes);

        $profile = StoreProfile::getProfile();
        $profile->update([
            'logo_path' => $logoPath,
            'updated_at' => now()->subMinute(),
        ]);

        $catalogResponse = $this->withHeaders([
            'Authorization' => 'Bearer test-sync-token',
        ])->getJson('/api/sync/catalog');

        $catalogResponse->assertOk();
        $exported = $catalogResponse->json('store_profile');
        $this->assertSame($logoPath, $exported['logo_path']);
        $this->assertSame(base64_encode($pngBytes), $exported['logo_base64']);

        // Receiving Desktop applies central Web catalog payload (pull = privileged sync allowed)
        Storage::disk('local')->delete($logoPath);
        $profile->update(['logo_path' => null, 'updated_at' => now()->subMinutes(5)]);

        $applier = app(SyncBatchApplier::class);
        $applier->apply([
            'store_profile' => [
                'nama_toko' => $profile->nama_toko,
                'logo_path' => $logoPath,
                'logo_base64' => base64_encode($pngBytes),
                'updated_at' => now()->toIso8601String(),
            ],
        ], allowPrivilegedSync: true);

        Storage::disk('local')->assertExists($logoPath);
        $this->assertSame($logoPath, $profile->refresh()->logo_path);

        // Clearing logo propagates deletion on pull
        $applier->apply([
            'store_profile' => [
                'nama_toko' => $profile->nama_toko,
                'logo_path' => null,
                'logo_base64' => null,
                'updated_at' => now()->addMinute()->toIso8601String(),
            ],
        ], allowPrivilegedSync: true);

        Storage::disk('local')->assertMissing($logoPath);
        $this->assertNull($profile->refresh()->logo_path);
    }

    public function test_app_name_syncs_and_clears_across_devices(): void
    {
        config(['sync.api_token' => 'test-sync-token']);

        $profile = StoreProfile::getProfile();
        $profile->update([
            'app_name' => 'KasirKu Sync',
            'updated_at' => now()->subMinute(),
        ]);

        $catalogResponse = $this->withHeaders([
            'Authorization' => 'Bearer test-sync-token',
        ])->getJson('/api/sync/catalog');

        $catalogResponse->assertOk();
        $this->assertSame('KasirKu Sync', $catalogResponse->json('store_profile.app_name'));

        $applier = app(SyncBatchApplier::class);
        $applier->apply([
            'store_profile' => [
                'nama_toko' => $profile->nama_toko,
                'app_name' => 'Outlet Beta',
                'updated_at' => now()->toIso8601String(),
            ],
        ], allowPrivilegedSync: true);

        $this->assertSame('Outlet Beta', $profile->refresh()->app_name);

        $applier->apply([
            'store_profile' => [
                'nama_toko' => $profile->nama_toko,
                'app_name' => null,
                'updated_at' => now()->addMinute()->toIso8601String(),
            ],
        ], allowPrivilegedSync: true);

        $this->assertNull($profile->refresh()->app_name);
    }

    public function test_sync_batch_blocks_admin_escalation_and_store_profile_overwrite(): void
    {
        config(['sync.api_token' => 'test-sync-token']);

        $admin = User::factory()->create([
            'email' => 'boss@mapos.com',
            'role' => UserRole::Admin,
            'password' => Hash::make('original-admin-pw'),
            'updated_at' => now()->subHour(),
        ]);

        $kasir = User::factory()->create([
            'email' => 'staff@mapos.com',
            'role' => UserRole::Kasir,
            'updated_at' => now()->subHour(),
        ]);

        $profile = StoreProfile::getProfile();
        $profile->update([
            'qris_static_payload' => 'LEGIT-QRIS',
            'updated_at' => now()->subHour(),
        ]);

        $this->withToken('test-sync-token')->postJson('/api/sync/batch', [
            'users' => [
                [
                    'name' => 'Hacked Admin',
                    'email' => 'boss@mapos.com',
                    'role' => 'admin',
                    'password' => Hash::make('attacker-pw'),
                    'updated_at' => now()->toIso8601String(),
                ],
                [
                    'name' => 'Promoted Kasir',
                    'email' => 'staff@mapos.com',
                    'role' => 'admin',
                    'updated_at' => now()->toIso8601String(),
                ],
                [
                    'name' => 'Rogue Admin',
                    'email' => 'rogue@mapos.com',
                    'role' => 'admin',
                    'password' => Hash::make('rogue-pw'),
                    'updated_at' => now()->toIso8601String(),
                ],
            ],
            'store_profile' => [
                'nama_toko' => 'HIJACKED STORE',
                'app_name' => 'Hijacked App',
                'qris_static_payload' => 'ATTACKER-QRIS',
                'updated_at' => now()->toIso8601String(),
            ],
        ])->assertOk();

        $this->assertTrue(Hash::check('original-admin-pw', $admin->refresh()->password));
        $this->assertSame(UserRole::Kasir, $kasir->refresh()->role);
        $this->assertDatabaseMissing('users', ['email' => 'rogue@mapos.com']);
        $this->assertSame('LEGIT-QRIS', $profile->refresh()->qris_static_payload);
        $this->assertNotSame('Hijacked App', $profile->refresh()->app_name);
    }
}
