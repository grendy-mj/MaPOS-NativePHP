<?php

namespace App\Livewire\Admin;

use App\Models\StoreProfile;
use App\Services\EscPosReceiptService;
use App\Services\QrisService;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Profil Toko - MaPOS')]
class ProfilToko extends Component
{
    use WithFileUploads;

    public string $nama_toko = '';

    public string $app_name = '';

    public string $slogan = '';

    public string $alamat = '';

    public string $telepon = '';

    public string $email = '';

    public string $website = '';

    public string $footer_struk = '';

    public string $ukuran_kertas = '58mm';

    public string $escpos_printer_name = '';

    public int $kasir_max_refund = 50000;

    public bool $qris_enabled = false;

    public string $qris_mode = 'manual_dynamic';

    public string $qris_static_payload = '';

    public string $qris_merchant_name = '';

    public string $qris_merchant_city = '';

    public string $qrisValidationError = '';

    public bool $showQrisTestModal = false;

    public string $qrisTestPayload = '';

    public $logo = null;

    public ?string $currentLogoPath = null;

    public function mount(): void
    {
        $profile = StoreProfile::getProfile();

        $this->nama_toko = $profile->nama_toko ?? 'MAPOS MINIMARKET';
        $this->app_name = (string) ($profile->app_name ?? '');
        $this->slogan = $profile->slogan ?? 'Sistem Kasir & Manajemen POS';
        $this->alamat = $profile->alamat ?? 'Jl. Soedirman No. 10';
        $this->telepon = $profile->telepon ?? '(085) 555-555-555';
        $this->email = $profile->email ?? '';
        $this->website = $profile->website ?? '';
        $this->footer_struk = $profile->footer_struk ?? 'Barang yang sudah dibeli tidak dapat ditukar/dikembalikan';
        $this->ukuran_kertas = $profile->ukuran_kertas ?? '58mm';
        $this->escpos_printer_name = $profile->escpos_printer_name ?? '';
        $this->kasir_max_refund = (int) ($profile->kasir_max_refund ?? 50000);
        $this->qris_enabled = (bool) ($profile->qris_enabled ?? false);
        $this->qris_mode = $profile->qris_mode ?: 'manual_dynamic';
        $this->qris_static_payload = $profile->qris_static_payload ?? '';
        $this->qris_merchant_name = $profile->qris_merchant_name ?? '';
        $this->qris_merchant_city = $profile->qris_merchant_city ?? '';
        $this->currentLogoPath = $profile->logo_path;
    }

    public function rules(): array
    {
        return [
            'nama_toko' => ['required', 'string', 'max:100'],
            'app_name' => ['nullable', 'string', 'max:60'],
            'slogan' => ['nullable', 'string', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'telepon' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'website' => ['nullable', 'string', 'max:100'],
            'footer_struk' => ['nullable', 'string', 'max:500'],
            'ukuran_kertas' => ['required', 'in:58mm,80mm'],
            'escpos_printer_name' => [
                'nullable',
                'string',
                'max:150',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (blank($value)) {
                        return;
                    }

                    try {
                        app(EscPosReceiptService::class)->normalizeShareTarget((string) $value);
                    } catch (\InvalidArgumentException $e) {
                        $fail($e->getMessage());
                    }
                },
            ],
            'kasir_max_refund' => ['required', 'integer', 'min:0'],
            'qris_enabled' => ['boolean'],
            'qris_mode' => ['required', 'in:manual_dynamic,manual_static'],
            'qris_static_payload' => [
                'nullable',
                'string',
                'max:1024',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $this->qris_enabled && blank($value)) {
                        return;
                    }

                    if ($this->qris_enabled && blank($value)) {
                        $fail('Payload QRIS statis wajib diisi saat QRIS Manual diaktifkan.');

                        return;
                    }

                    try {
                        $parsed = app(QrisService::class)->validateAndParseQris((string) $value);
                        $this->qris_merchant_name = $parsed['merchant_name'];
                        $this->qris_merchant_city = $parsed['merchant_city'];
                        $this->qrisValidationError = '';
                    } catch (\InvalidArgumentException $e) {
                        $this->qrisValidationError = $e->getMessage();
                        $fail($e->getMessage());
                    }
                },
            ],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_toko.required' => 'Nama toko wajib diisi.',
            'nama_toko.max' => 'Nama toko maksimal 100 karakter.',
            'app_name.max' => 'Nama aplikasi maksimal 60 karakter.',
            'ukuran_kertas.in' => 'Pilihan ukuran kertas harus 58mm atau 80mm.',
            'email.email' => 'Format alamat email tidak valid.',
            'kasir_max_refund.required' => 'Batas maksimal refund kasir wajib diisi.',
            'kasir_max_refund.integer' => 'Batas maksimal refund kasir harus berupa angka bulat.',
            'kasir_max_refund.min' => 'Batas maksimal refund kasir tidak boleh negatif.',
            'logo.image' => 'File logo harus berupa gambar.',
            'logo.mimes' => 'Format logo harus PNG, JPG, JPEG, atau WebP.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $validated = $this->validate();
        $validated['escpos_printer_name'] = filled($validated['escpos_printer_name'] ?? null)
            ? trim((string) $validated['escpos_printer_name'])
            : null;

        $profile = StoreProfile::getProfile();
        $brandingChanged = false;

        if ($this->logo) {
            if ($profile->logo_path && str_starts_with($profile->logo_path, 'store-logos/') && Storage::disk('local')->exists($profile->logo_path)) {
                Storage::disk('local')->delete($profile->logo_path);
            }

            $storedPath = $this->logo->store('store-logos', 'local');
            $validated['logo_path'] = $storedPath;
            $this->currentLogoPath = $storedPath;
            $this->logo = null;
            $brandingChanged = true;
        }

        unset($validated['logo']);
        $validated['app_name'] = filled($validated['app_name'] ?? null)
            ? trim((string) $validated['app_name'])
            : null;
        if ($validated['app_name'] !== $profile->app_name) {
            $brandingChanged = true;
        }
        $this->app_name = (string) ($validated['app_name'] ?? '');

        $validated['qris_static_payload'] = filled($validated['qris_static_payload'] ?? null)
            ? trim((string) $validated['qris_static_payload'])
            : null;
        $validated['qris_merchant_name'] = $validated['qris_static_payload'] ? ($this->qris_merchant_name ?: null) : null;
        $validated['qris_merchant_city'] = $validated['qris_static_payload'] ? ($this->qris_merchant_city ?: null) : null;

        $profile->update($validated);

        try {
            Flux::toast(variant: 'success', text: 'Profil toko dan format struk berhasil diperbarui.');
        } catch (\Throwable) {
        }

        if ($brandingChanged) {
            $this->redirect(route('admin.profil-toko'), navigate: true);
        }
    }

    public function updatedQrisStaticPayload(): void
    {
        $this->validateQrisPreview();
    }

    public function validateQrisPreview(): void
    {
        $payload = trim($this->qris_static_payload);
        if ($payload === '') {
            $this->qris_merchant_name = '';
            $this->qris_merchant_city = '';
            $this->qrisValidationError = '';

            return;
        }

        try {
            $parsed = app(QrisService::class)->validateAndParseQris($payload);
            $this->qris_merchant_name = $parsed['merchant_name'];
            $this->qris_merchant_city = $parsed['merchant_city'];
            $this->qrisValidationError = '';
        } catch (\InvalidArgumentException $e) {
            $this->qris_merchant_name = '';
            $this->qris_merchant_city = '';
            $this->qrisValidationError = $e->getMessage();
        }
    }

    public function openQrisTestModal(QrisService $qris): void
    {
        $payload = trim($this->qris_static_payload);
        if ($payload === '') {
            try {
                Flux::toast(variant: 'warning', text: 'Isi atau unggah QRIS statis terlebih dahulu.');
            } catch (\Throwable) {
            }

            return;
        }

        try {
            $this->qrisTestPayload = $this->qris_mode === 'manual_dynamic'
                ? $qris->generateDynamicQris($payload, 100)
                : $qris->validateAndParseQris($payload)['payload'];
            $this->showQrisTestModal = true;
            $this->dispatch('render-qris-test', payload: $this->qrisTestPayload);
        } catch (\Throwable $e) {
            try {
                Flux::toast(variant: 'danger', text: $e->getMessage());
            } catch (\Throwable) {
            }
        }
    }

    public function clearAppName(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        StoreProfile::getProfile()->update(['app_name' => null]);
        $this->app_name = '';

        try {
            Flux::toast(variant: 'success', text: 'Nama aplikasi berhasil disembunyikan.');
        } catch (\Throwable) {
        }

        $this->redirect(route('admin.profil-toko'), navigate: true);
    }

    public function removeLogo(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $profile = StoreProfile::getProfile();
        if ($profile->logo_path && str_starts_with($profile->logo_path, 'store-logos/') && Storage::disk('local')->exists($profile->logo_path)) {
            Storage::disk('local')->delete($profile->logo_path);
        }

        $profile->update(['logo_path' => null]);
        $this->currentLogoPath = null;
        $this->logo = null;

        try {
            Flux::toast(variant: 'success', text: 'Logo aplikasi berhasil dihapus.');
        } catch (\Throwable) {
        }

        $this->redirect(route('admin.profil-toko'), navigate: true);
    }

    public function testEscPosPrint(EscPosReceiptService $escPos): void
    {
        $printerName = trim($this->escpos_printer_name);
        if ($printerName === '') {
            try {
                Flux::toast(variant: 'warning', text: 'Isi nama share printer USB terlebih dahulu.');
            } catch (\Throwable) {
            }

            return;
        }

        try {
            $profile = StoreProfile::getProfile();
            $profile->fill([
                'nama_toko' => $this->nama_toko ?: $profile->nama_toko,
                'slogan' => $this->slogan,
                'alamat' => $this->alamat,
                'telepon' => $this->telepon,
                'ukuran_kertas' => $this->ukuran_kertas,
                'escpos_printer_name' => $printerName,
            ]);

            $bytes = $escPos->buildTestReceipt($profile, $this->ukuran_kertas);
            $escPos->sendRaw($bytes, $printerName);

            try {
                Flux::toast(variant: 'success', text: "Tes cetak ESC/POS berhasil dikirim ke [{$printerName}].");
            } catch (\Throwable) {
            }
        } catch (\Throwable $e) {
            try {
                Flux::toast(variant: 'danger', text: $e->getMessage());
            } catch (\Throwable) {
            }
        }
    }

    public function render()
    {
        return view('livewire.admin.profil-toko');
    }
}
