<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;

/**
 * @property int $id
 * @property string $nama_toko
 * @property string|null $app_name
 * @property string|null $slogan
 * @property string|null $alamat
 * @property string|null $telepon
 * @property string|null $email
 * @property string|null $website
 * @property string|null $footer_struk
 * @property string $ukuran_kertas
 * @property string|null $escpos_printer_name
 * @property int $kasir_max_refund
 * @property bool $qris_enabled
 * @property string $qris_mode
 * @property string|null $qris_static_payload
 * @property string|null $qris_merchant_name
 * @property string|null $qris_merchant_city
 * @property string|null $sync_server_url
 * @property string|null $sync_api_token
 * @property string|null $sync_branch_id
 * @property string|null $sync_branch_name
 * @property string|null $logo_path
 */
class StoreProfile extends Model
{
    use HasFactory;

    protected $table = 'store_profiles';

    protected $fillable = [
        'nama_toko',
        'app_name',
        'slogan',
        'alamat',
        'telepon',
        'email',
        'website',
        'footer_struk',
        'ukuran_kertas',
        'escpos_printer_name',
        'kasir_max_refund',
        'qris_enabled',
        'qris_mode',
        'qris_static_payload',
        'qris_merchant_name',
        'qris_merchant_city',
        'sync_server_url',
        'sync_api_token',
        'sync_branch_id',
        'sync_branch_name',
        'logo_path',
    ];

    /** @var list<string> */
    protected $hidden = [
        'sync_server_url',
        'sync_api_token',
        'sync_branch_id',
        'sync_branch_name',
    ];

    protected function casts(): array
    {
        return [
            'kasir_max_refund' => 'integer',
            'qris_enabled' => 'boolean',
            'sync_api_token' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static fn () => Once::flush());
        static::deleted(static fn () => Once::flush());
    }

    /**
     * Resolve effective sync connection configuration from SQLite settings with .env fallback.
     *
     * @return array{server_url: string, api_token: string, branch_id: string, branch_name: string, has_custom_token: bool}
     */
    public static function resolveSyncConfig(): array
    {
        if (app()->runningUnitTests()) {
            return static::computeSyncConfig();
        }

        return once(fn (): array => static::computeSyncConfig());
    }

    /**
     * @return array{server_url: string, api_token: string, branch_id: string, branch_name: string, has_custom_token: bool}
     */
    protected static function computeSyncConfig(): array
    {
        $serverUrl = rtrim((string) config('sync.server_url', 'http://127.0.0.1:8080'), '/');
        $apiToken = (string) config('sync.api_token', '');
        $branchId = (string) config('sync.branch_id', 'branch-utama');
        $branchName = (string) config('sync.branch_name', 'Cabang Utama');
        $hasCustomToken = false;

        try {
            $profile = static::query()->first();
            if ($profile) {
                if (filled($profile->sync_server_url)) {
                    $serverUrl = rtrim((string) $profile->sync_server_url, '/');
                }
                if (filled($profile->sync_branch_id)) {
                    $branchId = (string) $profile->sync_branch_id;
                }
                if (filled($profile->sync_branch_name)) {
                    $branchName = (string) $profile->sync_branch_name;
                }

                try {
                    if (filled($profile->sync_api_token)) {
                        $apiToken = (string) $profile->sync_api_token;
                        $hasCustomToken = true;
                    }
                } catch (DecryptException) {
                    // Fallback to config token if backup came from a different APP_KEY
                }
            }
        } catch (\Throwable) {
            // Table/column may not exist yet during initial migration
        }

        return [
            'server_url' => $serverUrl,
            'api_token' => $apiToken,
            'branch_id' => $branchId,
            'branch_name' => $branchName,
            'has_custom_token' => $hasCustomToken,
        ];
    }

    /**
     * Optional short terminal/branch prefix for offline-unique document numbers.
     */
    public static function transactionBranchPrefix(): ?string
    {
        $branchId = static::resolveSyncConfig()['branch_id'];
        if ($branchId === '' || $branchId === 'branch-utama') {
            return null;
        }

        $sanitized = substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper($branchId)), 0, 8);

        return $sanitized !== '' ? $sanitized : null;
    }

    public static function logoUrl(): ?string
    {
        try {
            $profile = static::getProfile();
            $path = (string) ($profile->logo_path ?? '');
            if ($path === '' || ! str_starts_with($path, 'store-logos/') || str_contains($path, '..')) {
                return null;
            }

            if (! Storage::disk('local')->exists($path)) {
                return null;
            }

            return route('store-logo', ['v' => $profile->updated_at?->timestamp ?? 0]);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function displayAppName(): ?string
    {
        try {
            $profile = static::getProfile();
            $name = trim((string) ($profile->app_name ?? ''));

            return $name !== '' ? $name : null;
        } catch (\Throwable) {
            return config('app.name', 'MaPOS');
        }
    }

    /**
     * Dapatkan instance profil toko tunggal. Jika belum ada di database,
     * buat record default standar retail MaPOS secara otomatis.
     */
    public static function getProfile(): self
    {
        $resolver = fn (): self => static::firstOrCreate([], [
            'nama_toko' => 'MAPOS MINIMARKET',
            'app_name' => 'MaPOS',
            'slogan' => 'Sistem Kasir & Manajemen POS',
            'alamat' => 'Jl. Soedirman No. 10',
            'telepon' => '(085) 555-555-555',
            'email' => 'toko@mapos.local',
            'website' => null,
            'footer_struk' => 'Barang yang sudah dibeli tidak dapat ditukar/dikembalikan',
            'ukuran_kertas' => '58mm',
            'escpos_printer_name' => null,
            'kasir_max_refund' => 50000,
        ]);

        return app()->runningUnitTests() ? $resolver() : once($resolver);
    }
}
