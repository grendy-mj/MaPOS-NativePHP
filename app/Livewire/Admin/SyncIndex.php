<?php

namespace App\Livewire\Admin;

use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Pengeluaran;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StoreProfile;
use App\Services\SyncService;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Layout('layouts.app')]
#[Title('Sinkronisasi Server - MaPOS')]
class SyncIndex extends Component
{
    public ?bool $serverOnline = null;

    public string $lastStatusMessage = '';

    public ?string $lastServerTime = null;

    public string $lastSyncSummary = '';

    // Pengaturan Koneksi Sync (disimpan di SQLite agar tidak perlu rebuild .exe)
    public bool $showSyncConfigModal = false;

    public string $syncServerUrl = '';

    public string $syncBranchId = '';

    public string $syncBranchName = '';

    public string $syncApiToken = '';

    public string $adminPassword = '';

    public function openSyncConfig(): void
    {
        $resolved = StoreProfile::resolveSyncConfig();

        $this->syncServerUrl = $resolved['server_url'];
        $this->syncBranchId = $resolved['branch_id'];
        $this->syncBranchName = $resolved['branch_name'];
        $this->syncApiToken = '';
        $this->adminPassword = '';
        $this->resetValidation();
        $this->showSyncConfigModal = true;
    }

    public function saveSyncConfig(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->validate([
            'syncServerUrl' => ['required', 'url', 'max:255'],
            'syncBranchId' => ['required', 'string', 'max:40', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'syncBranchName' => ['required', 'string', 'max:100'],
            'syncApiToken' => ['nullable', 'string', 'max:255'],
            'adminPassword' => ['required', 'string', 'current_password'],
        ], [
            'syncServerUrl.required' => 'URL server sinkronisasi wajib diisi.',
            'syncServerUrl.url' => 'Format URL server tidak valid.',
            'syncBranchId.regex' => 'Kode cabang hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'adminPassword.required' => 'Masukkan kata sandi admin untuk menyimpan perubahan.',
            'adminPassword.current_password' => 'Kata sandi admin tidak sesuai.',
        ]);

        $normalizedUrl = rtrim(trim($this->syncServerUrl), '/');
        $parsed = parse_url($normalizedUrl);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if ($scheme === 'http' && ! $this->isLocalOrLanHost($host)) {
            $this->addError('syncServerUrl', 'Gunakan HTTPS untuk server publik/internet demi keamanan token.');

            return;
        }

        $current = StoreProfile::resolveSyncConfig();
        $currentHost = strtolower((string) parse_url($current['server_url'], PHP_URL_HOST));
        $hostChanged = $host !== $currentHost;

        if ($hostChanged && $normalizedUrl !== $current['server_url'] && blank($this->syncApiToken)) {
            $this->addError('syncApiToken', 'Masukkan Token API saat mengubah URL Server.');

            return;
        }

        $profile = StoreProfile::getProfile();
        $updates = [
            'sync_server_url' => $normalizedUrl,
            'sync_branch_id' => trim($this->syncBranchId),
            'sync_branch_name' => trim($this->syncBranchName),
        ];

        if (filled($this->syncApiToken)) {
            $updates['sync_api_token'] = trim($this->syncApiToken);
        }

        $profile->update($updates);

        $this->syncApiToken = '';
        $this->adminPassword = '';
        $this->showSyncConfigModal = false;
        $this->serverOnline = null;
        $this->lastSyncSummary = "Konfigurasi server sync diperbarui ke {$normalizedUrl} ({$updates['sync_branch_id']}).";

        try {
            Flux::toast(variant: 'success', text: 'Konfigurasi server sinkronisasi berhasil disimpan.');
        } catch (\Throwable) {
        }
    }

    public function resetSyncConfig(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->validate([
            'adminPassword' => ['required', 'string', 'current_password'],
        ], [
            'adminPassword.required' => 'Masukkan kata sandi admin untuk mereset konfigurasi.',
            'adminPassword.current_password' => 'Kata sandi admin tidak sesuai.',
        ]);

        StoreProfile::getProfile()->update([
            'sync_server_url' => null,
            'sync_api_token' => null,
            'sync_branch_id' => null,
            'sync_branch_name' => null,
        ]);

        $this->syncApiToken = '';
        $this->adminPassword = '';
        $this->showSyncConfigModal = false;
        $this->serverOnline = null;
        $this->lastSyncSummary = 'Konfigurasi server sync dikembalikan ke bawaan (.env).';

        try {
            Flux::toast(variant: 'success', text: 'Konfigurasi server dikembalikan ke pengaturan bawaan.');
        } catch (\Throwable) {
        }
    }

    protected function isLocalOrLanHost(string $host): bool
    {
        if (in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || str_ends_with($host, '.local')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return false;
    }

    public function testConnection(SyncService $syncService): void
    {
        $result = $syncService->ping();
        $this->serverOnline = $result['success'];
        $this->lastStatusMessage = $result['message'];
        $this->lastServerTime = $result['server_time'];

        try {
            Flux::toast(
                variant: $result['success'] ? 'success' : 'danger',
                text: $result['success'] ? 'Server Sinkronisasi Terhubung.' : $result['message']
            );
        } catch (\Throwable) {
        }
    }

    public function pushPendingSales(SyncService $syncService): void
    {
        $batch = $syncService->pushAllOperational();
        $totalSales = (int) ($batch['sales_count'] ?? 0);
        $sales = ['success' => true, 'count' => $totalSales, 'message' => ''];

        if ($batch['success']) {
            $sales = $syncService->pushSales(200);
            $totalSales += (int) ($sales['count'] ?? 0);
        }

        $ok = $batch['success'] && $sales['success'];
        $this->serverOnline = $ok;
        $this->lastSyncSummary = $ok
            ? "Push selesai: {$totalSales} transaksi penjualan dikirim beserta data shift, master, pembelian, retur, dan penggajian."
            : trim($batch['message'].' '.$sales['message']);

        try {
            Flux::toast(variant: $ok ? 'success' : 'danger', text: $this->lastSyncSummary);
        } catch (\Throwable) {
        }
    }

    public function pullMasterCatalog(SyncService $syncService): void
    {
        $result = $syncService->pullCatalog();

        $this->serverOnline = $result['success'] ? true : $this->serverOnline;
        $this->lastSyncSummary = $result['success']
            ? "Pull selesai: {$result['count']} produk & data master diperbarui dari server."
            : $result['message'];

        try {
            Flux::toast(variant: $result['success'] ? 'success' : 'danger', text: $this->lastSyncSummary);
        } catch (\Throwable) {
        }
    }

    public function runFullSync(SyncService $syncService): void
    {
        $result = $syncService->syncAll();

        $this->serverOnline = $result['success'] ? true : $this->serverOnline;
        $this->lastSyncSummary = $result['message'];

        try {
            Flux::toast(variant: $result['success'] ? 'success' : 'danger', text: $result['message']);
        } catch (\Throwable) {
        }
    }

    public function createLocalBackup(): ?string
    {
        $dbPath = $this->resolveSqliteDatabasePath();
        if (! $dbPath || $dbPath === ':memory:' || ! file_exists($dbPath)) {
            $msg = 'Database aktif bukan file SQLite lokal yang dapat di-backup.';
            $this->lastSyncSummary = $msg;

            try {
                Flux::toast(variant: 'warning', text: $msg);
            } catch (\Throwable) {
            }

            return null;
        }

        $backupDir = storage_path('app/backups');
        File::ensureDirectoryExists($backupDir);

        $filename = 'mapos-backup-'.now()->format('Ymd-His').'.sqlite';
        $destPath = $backupDir.DIRECTORY_SEPARATOR.$filename;

        $this->exportSqliteSnapshot($dbPath, $destPath);

        $this->lastSyncSummary = "Backup SQLite berhasil dibuat: {$filename}";

        try {
            Flux::toast(variant: 'success', text: "Snapshot backup [{$filename}] berhasil disimpan.");
        } catch (\Throwable) {
        }

        return $destPath;
    }

    public function downloadSqliteBackup(): ?BinaryFileResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $destPath = $this->createLocalBackup();
        if (! $destPath || ! file_exists($destPath)) {
            return null;
        }

        return response()->download($destPath, basename($destPath));
    }

    public function downloadSavedBackup(string $filename): ?BinaryFileResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $safeName = basename($filename);
        if (! str_ends_with($safeName, '.sqlite')) {
            return null;
        }

        $path = storage_path('app/backups'.DIRECTORY_SEPARATOR.$safeName);
        if (! file_exists($path)) {
            return null;
        }

        return response()->download($path, $safeName);
    }

    public function deleteBackup(string $filename): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $safeName = basename($filename);
        if (! str_ends_with($safeName, '.sqlite')) {
            return;
        }

        $path = storage_path('app/backups'.DIRECTORY_SEPARATOR.$safeName);
        if (file_exists($path)) {
            File::delete($path);
            $this->lastSyncSummary = "File backup [{$safeName}] dihapus.";
        }
    }

    protected function resolveSqliteDatabasePath(): ?string
    {
        $defaultConn = (string) config('database.default');
        if (config("database.connections.{$defaultConn}.driver") !== 'sqlite') {
            return null;
        }

        return config("database.connections.{$defaultConn}.database");
    }

    protected function exportSqliteSnapshot(string $sourcePath, string $destPath): void
    {
        try {
            $escaped = str_replace("'", "''", str_replace('\\', '/', $destPath));
            DB::statement("VACUUM INTO '{$escaped}'");
        } catch (\Throwable) {
            File::copy($sourcePath, $destPath);
        }
    }

    public function render()
    {
        $dbPath = $this->resolveSqliteDatabasePath();
        $dbFileExists = $dbPath && $dbPath !== ':memory:' && file_exists($dbPath);
        $backupDir = storage_path('app/backups');
        $backups = [];

        if (is_dir($backupDir)) {
            foreach (File::files($backupDir) as $file) {
                if ($file->getExtension() !== 'sqlite') {
                    continue;
                }

                $backups[] = [
                    'name' => $file->getFilename(),
                    'size_kb' => round($file->getSize() / 1024, 1),
                    'modified_at' => date('d/m/Y H:i', $file->getMTime()),
                ];
            }

            usort($backups, fn (array $a, array $b): int => strcmp($b['name'], $a['name']));
        }

        $resolvedSync = StoreProfile::resolveSyncConfig();

        return view('livewire.admin.sync-index', [
            'serverUrl' => $resolvedSync['server_url'],
            'branchId' => $resolvedSync['branch_id'],
            'branchName' => $resolvedSync['branch_name'],
            'hasCustomToken' => $resolvedSync['has_custom_token'],
            'dbDriver' => config('database.default'),
            'sqlitePath' => $dbPath ?: '-',
            'sqliteSizeKb' => $dbFileExists ? round(filesize($dbPath) / 1024, 1) : null,
            'sqliteModifiedAt' => $dbFileExists ? date('d/m/Y H:i', filemtime($dbPath)) : null,
            'backups' => array_slice($backups, 0, 10),
            'unsyncedSalesCount' => Sale::whereNull('synced_at')->count(),
            'syncedSalesCount' => Sale::whereNotNull('synced_at')->count(),
            'counts' => [
                'products' => Product::count(),
                'customers' => Customer::count(),
                'employees' => Employee::count(),
                'cash_shifts' => CashShift::count(),
                'purchases' => Purchase::count(),
                'returns' => SaleReturn::count() + PurchaseReturn::count(),
                'payrolls' => Payroll::count(),
                'pengeluarans' => Pengeluaran::count(),
            ],
        ]);
    }
}
