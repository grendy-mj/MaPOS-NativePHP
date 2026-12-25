<?php

namespace App\Providers;

use App\Models\StoreProfile;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\Window;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    /**
     * Dijalankan otomatis saat aplikasi desktop NativePHP pertama kali di-booting.
     */
    public function boot(): void
    {
        // 1. Sembunyikan menu bar bawaan Electron (File, Edit, View, dsb) agar border garis putih hilang
        Menu::create();

        // 2. Buka jendela utama aplikasi desktop
        $windowAppName = 'MaPOS';
        try {
            if (Schema::hasTable('store_profiles') && Schema::hasColumn('store_profiles', 'app_name')) {
                $row = StoreProfile::query()->first(['app_name']);
                if ($row !== null) {
                    $rawName = trim((string) ($row->app_name ?? ''));
                    $windowAppName = $rawName !== '' ? $rawName : null;
                }
            }
        } catch (\Throwable) {
            $windowAppName = 'MaPOS';
        }
        $windowTitle = $windowAppName !== null ? "{$windowAppName} - Manajemen POS v1.1.4" : 'POS v1.1.4';

        Window::open()
            ->title($windowTitle)
            ->width(1280)
            ->height(800)
            ->minWidth(1024)
            ->minHeight(700)
            ->hideMenu()
            ->showDevTools(false);

        // 3. Pastikan migrasi & seed awal hanya berjalan saat versi berubah atau DB baru dibuat
        try {
            $appVersion = (string) config('nativephp.version', '1.1.4');
            $markerPath = storage_path('app/.desktop_boot_version');
            $needsBootSync = ! is_file($markerPath)
                || trim((string) @file_get_contents($markerPath)) !== $appVersion
                || ! Schema::hasTable('users');

            if ($needsBootSync) {
                if (config('nativephp-internal.running')) {
                    Artisan::call('migrate', ['--force' => true]);
                }

                if (User::count() === 0) {
                    Artisan::call('db:seed', ['--force' => true]);
                }

                @file_put_contents($markerPath, $appVersion);
            }
        } catch (\Throwable $e) {
            Log::error('Desktop boot migration/seed error: '.$e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    /**
     * Pengaturan direktif php.ini khusus desktop (jika diperlukan).
     */
    public function phpIni(): array
    {
        $isLocal = app()->environment('local');

        return [
            'memory_limit' => '512M',
            'display_errors' => $isLocal ? '1' : '0',
            'error_reporting' => $isLocal ? 'E_ALL' : 'E_NONE',
            'opcache.enable' => '1',
            'opcache.enable_cli' => '1',
            'opcache.validate_timestamps' => $isLocal ? '1' : '0',
            'opcache.revalidate_freq' => $isLocal ? '2' : '0',
            'opcache.enable_file_override' => $isLocal ? '0' : '1',
            'opcache.max_accelerated_files' => '20000',
            'opcache.interned_strings_buffer' => '16',
            'realpath_cache_size' => '8192K',
            'realpath_cache_ttl' => $isLocal ? '120' : '86400',
        ];
    }
}
