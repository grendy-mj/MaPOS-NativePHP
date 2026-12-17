<?php

namespace App\Livewire\Admin;

use App\Models\StoreProfile;
use App\Services\EscPosReceiptService;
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

    public string $slogan = '';

    public string $alamat = '';

    public string $telepon = '';

    public string $email = '';

    public string $website = '';

    public string $footer_struk = '';

    public string $ukuran_kertas = '58mm';

    public string $escpos_printer_name = '';

    public int $kasir_max_refund = 50000;

    public $logo = null;

    public ?string $currentLogoPath = null;

    public function mount(): void
    {
        $profile = StoreProfile::getProfile();

        $this->nama_toko = $profile->nama_toko ?? 'MAPOS MINIMARKET';
        $this->slogan = $profile->slogan ?? 'Sistem Kasir & Manajemen POS';
        $this->alamat = $profile->alamat ?? 'Jl. Soedirman No. 10';
        $this->telepon = $profile->telepon ?? '(085) 555-555-555';
        $this->email = $profile->email ?? '';
        $this->website = $profile->website ?? '';
        $this->footer_struk = $profile->footer_struk ?? 'Barang yang sudah dibeli tidak dapat ditukar/dikembalikan';
        $this->ukuran_kertas = $profile->ukuran_kertas ?? '58mm';
        $this->escpos_printer_name = $profile->escpos_printer_name ?? '';
        $this->kasir_max_refund = (int) ($profile->kasir_max_refund ?? 50000);
        $this->currentLogoPath = $profile->logo_path;
    }

    public function rules(): array
    {
        return [
            'nama_toko' => ['required', 'string', 'max:100'],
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
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_toko.required' => 'Nama toko wajib diisi.',
            'nama_toko.max' => 'Nama toko maksimal 100 karakter.',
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
        $validated = $this->validate();
        $validated['escpos_printer_name'] = filled($validated['escpos_printer_name'] ?? null)
            ? trim((string) $validated['escpos_printer_name'])
            : null;

        $profile = StoreProfile::getProfile();

        if ($this->logo) {
            if ($profile->logo_path && str_starts_with($profile->logo_path, 'store-logos/') && Storage::disk('local')->exists($profile->logo_path)) {
                Storage::disk('local')->delete($profile->logo_path);
            }

            $storedPath = $this->logo->store('store-logos', 'local');
            $validated['logo_path'] = $storedPath;
            $this->currentLogoPath = $storedPath;
            $this->logo = null;
        }

        unset($validated['logo']);
        $profile->update($validated);

        try {
            Flux::toast(variant: 'success', text: 'Profil toko dan format struk berhasil diperbarui.');
        } catch (\Throwable) {
        }
    }

    public function removeLogo(): void
    {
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
