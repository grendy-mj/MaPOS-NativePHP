<?php

namespace App\Livewire\Admin;

use App\Enums\StockMovementType;
use App\Models\Golongan;
use App\Models\Product;
use App\Models\StockMovement;
use App\Repositories\ProductRepository;
use App\Services\BarcodeService;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Form Produk - MaPOS')]
class ProdukForm extends Component
{
    public ?string $productId = null;

    public bool $isEditing = false;

    public string $golongan_id = '';

    public string $kode_produk = '';

    public string $nama = '';

    public string $satuan = 'pcs';

    public $harga_beli = 0;

    public $harga_retail = 0;

    public $harga_grosir_1 = null;

    public $min_qty_grosir_1 = null;

    public $harga_grosir_2 = null;

    public $min_qty_grosir_2 = null;

    public $harga_grosir_3 = null;

    public $min_qty_grosir_3 = null;

    public $diskon = 0;

    public ?string $promo_mulai = null;

    public ?string $promo_sampai = null;

    public $stok_etalase = 0;

    public $stok_gudang = 0;

    public $min_stok = 5;

    public string $barcodeNotice = '';

    public string $barcodeNoticeType = 'info';

    public bool $showNameSuggestions = false;

    public ?string $copiedFromName = null;

    public function mount(?string $id = null): void
    {
        if ($id) {
            $this->isEditing = true;
            $this->productId = $id;

            $product = Product::findOrFail($id);
            $this->golongan_id = $product->golongan_id;
            $this->kode_produk = $product->kode_produk;
            $this->nama = $product->nama;
            $this->satuan = $product->satuan;
            $this->harga_beli = $product->harga_beli;
            $this->harga_retail = $product->harga_retail;
            $this->harga_grosir_1 = $product->harga_grosir_1;
            $this->min_qty_grosir_1 = $product->min_qty_grosir_1;
            $this->harga_grosir_2 = $product->harga_grosir_2;
            $this->min_qty_grosir_2 = $product->min_qty_grosir_2;
            $this->harga_grosir_3 = $product->harga_grosir_3;
            $this->min_qty_grosir_3 = $product->min_qty_grosir_3;
            $this->diskon = $product->diskon;
            $this->promo_mulai = $product->promo_mulai?->format('Y-m-d');
            $this->promo_sampai = $product->promo_sampai?->format('Y-m-d');
            $this->stok_etalase = $product->stok_etalase;
            $this->stok_gudang = $product->stok_gudang;
            $this->min_stok = $product->min_stok;

            $this->checkBarcodeValidity();
        } else {
            // Pilih golongan pertama sebagai default
            $first = Golongan::orderBy('kode_golongan')->first();
            if ($first) {
                $this->golongan_id = $first->id;
            }

            $copyId = request()->query('copy');
            if ($copyId) {
                $source = Product::find($copyId);
                if ($source) {
                    $this->applyTemplateFromProduct($source);
                }
            }

            $barcodeParam = request()->query('barcode');
            if ($barcodeParam) {
                $this->kode_produk = trim($barcodeParam);
                $this->checkBarcodeValidity();
            }
        }
    }

    public function updatedNama(): void
    {
        if (blank($this->nama)) {
            $this->copiedFromName = null;
            $this->showNameSuggestions = false;

            return;
        }

        if ($this->copiedFromName !== null) {
            $leadingWord = strtok(trim($this->copiedFromName), ' ') ?: '';
            if ($leadingWord !== '' && ! str_starts_with(mb_strtolower(trim($this->nama)), mb_strtolower($leadingWord))) {
                $this->copiedFromName = null;
            }
        }

        $this->showNameSuggestions = ! $this->isEditing
            && $this->copiedFromName === null
            && strlen(trim($this->nama)) >= 2;
    }

    public function dismissNameSuggestions(): void
    {
        $this->showNameSuggestions = false;
    }

    public function applyTemplate(string $productId): void
    {
        if ($this->isEditing) {
            return;
        }

        $source = Product::find($productId);
        if (! $source) {
            return;
        }

        $this->applyTemplateFromProduct($source);
        $this->showNameSuggestions = false;
        $this->dispatch(blank($this->kode_produk) ? 'focus-barcode-input' : 'focus-name-input');

        try {
            Flux::toast(variant: 'success', text: "Harga & kategori disalin dari [{$source->nama}].");
        } catch (\Throwable) {
        }
    }

    protected function applyTemplateFromProduct(Product $source): void
    {
        $this->golongan_id = $source->golongan_id;
        $this->nama = $source->nama;
        $this->satuan = $source->satuan;
        $this->harga_beli = $source->harga_beli;
        $this->harga_retail = $source->harga_retail;
        $this->harga_grosir_1 = $source->harga_grosir_1;
        $this->min_qty_grosir_1 = $source->min_qty_grosir_1;
        $this->harga_grosir_2 = $source->harga_grosir_2;
        $this->min_qty_grosir_2 = $source->min_qty_grosir_2;
        $this->harga_grosir_3 = $source->harga_grosir_3;
        $this->min_qty_grosir_3 = $source->min_qty_grosir_3;
        $this->diskon = $source->diskon;
        $this->promo_mulai = $source->promo_mulai?->format('Y-m-d');
        $this->promo_sampai = $source->promo_sampai?->format('Y-m-d');
        $this->min_stok = $source->min_stok;
        $this->stok_etalase = 0;
        $this->stok_gudang = 0;
        $this->copiedFromName = $source->nama;
    }

    public function generateInternalBarcode(BarcodeService $service): void
    {
        if (! $this->golongan_id) {
            Flux::toast(variant: 'warning', text: 'Pilih Golongan terlebih dahulu sebelum membuat barcode internal.');

            return;
        }

        $golongan = Golongan::find($this->golongan_id);
        if (! $golongan) {
            return;
        }

        // Tentukan nomor urut berikutnya yang belum terpakai di database
        $this->kode_produk = $service->generateNextInternalCode($golongan->id, $golongan->kode_golongan, $this->kode_produk);

        $this->checkBarcodeValidity();
        Flux::toast(variant: 'success', text: "Kode barcode internal EAN-13 berhasil dibuat: {$this->kode_produk}");
    }

    public function updatedKodeProduk(): void
    {
        $this->checkBarcodeValidity();
    }

    public function checkBarcodeValidity(): void
    {
        $this->kode_produk = trim($this->kode_produk);
        if (empty($this->kode_produk)) {
            $this->barcodeNotice = '';
            $this->barcodeNoticeType = 'info';

            return;
        }

        $service = app(BarcodeService::class);
        $type = $service->detectBarcodeType($this->kode_produk);
        $isWarning = false;
        $isSuccess = false;

        if (strlen($this->kode_produk) === 13 && ctype_digit($this->kode_produk)) {
            if ($service->validateEan13($this->kode_produk)) {
                $this->barcodeNotice = 'Barcode EAN-13 valid (Check digit sesuai).';
                $isSuccess = true;
            } else {
                $expected = $service->calculateEan13CheckDigit(substr($this->kode_produk, 0, 12));
                $this->barcodeNotice = "Check digit EAN-13 tidak cocok! Digit terakhir seharusnya {$expected}.";
                $isWarning = true;
            }
        } else {
            $this->barcodeNotice = "Format terdeteksi: {$type}";
        }

        // Cek apakah barcode sudah terdaftar di produk lain
        $existing = Product::where('kode_produk', $this->kode_produk)
            ->when($this->productId, fn ($q) => $q->where('id', '!=', $this->productId))
            ->first();

        if ($existing) {
            $this->barcodeNotice .= " PERHATIAN: Barcode ini sudah terdaftar pada produk [{$existing->nama}]!";
            $isWarning = true;
        }

        $this->barcodeNoticeType = $isWarning ? 'warning' : ($isSuccess ? 'success' : 'info');
    }

    public function save(ProductRepository $repository): void
    {
        $product = $this->persistProduct($repository);

        $message = $this->isEditing
            ? "Data produk [{$product->nama}] berhasil diperbarui."
            : "Produk baru [{$product->nama}] berhasil ditambahkan.";

        try {
            Flux::toast(variant: 'success', text: $message);
        } catch (\Throwable) {
        }

        $this->redirect(route('admin.produk.index'), navigate: true);
    }

    public function saveAndAddAnother(ProductRepository $repository): void
    {
        if ($this->isEditing) {
            $this->save($repository);

            return;
        }

        $product = $this->persistProduct($repository);

        $this->kode_produk = '';
        $this->barcodeNotice = '';
        $this->barcodeNoticeType = 'info';
        $this->stok_etalase = 0;
        $this->stok_gudang = 0;
        $this->copiedFromName = $product->nama;
        $this->showNameSuggestions = false;
        $this->resetValidation();
        $this->dispatch('focus-barcode-input');

        try {
            Flux::toast(variant: 'success', text: "Produk [{$product->nama}] disimpan. Silakan scan/isi varian berikutnya.");
        } catch (\Throwable) {
        }
    }

    protected function persistProduct(ProductRepository $repository): Product
    {
        $uniqueRule = Rule::unique('products', 'kode_produk');
        if ($this->isEditing && $this->productId) {
            $uniqueRule->ignore($this->productId);
        }

        $this->validate([
            'golongan_id' => ['required', 'exists:golongans,id'],
            'kode_produk' => ['required', 'string', 'max:50', $uniqueRule],
            'nama' => ['required', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:20'],
            'harga_beli' => ['required', 'numeric', 'min:0'],
            'harga_retail' => ['required', 'numeric', 'min:0'],
            'harga_grosir_1' => ['nullable', 'numeric', 'min:0'],
            'min_qty_grosir_1' => ['nullable', 'integer', 'min:2'],
            'harga_grosir_2' => ['nullable', 'numeric', 'min:0'],
            'min_qty_grosir_2' => ['nullable', 'integer', 'min:2'],
            'harga_grosir_3' => ['nullable', 'numeric', 'min:0'],
            'min_qty_grosir_3' => ['nullable', 'integer', 'min:2'],
            'diskon' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'promo_mulai' => ['nullable', 'date'],
            'promo_sampai' => ['nullable', 'date', ...($this->promo_mulai ? ['after_or_equal:promo_mulai'] : [])],
            'stok_etalase' => ['required', 'integer', 'min:0'],
            'stok_gudang' => ['required', 'integer', 'min:0'],
            'min_stok' => ['required', 'integer', 'min:0'],
        ], [
            'kode_produk.required' => 'Kode barcode produk wajib diisi.',
            'kode_produk.unique' => 'Kode barcode ini sudah terdaftar untuk produk lain.',
            'golongan_id.required' => 'Pilih golongan produk.',
            'nama.required' => 'Nama produk wajib diisi.',
            'satuan.required' => 'Satuan produk wajib diisi.',
            'min_qty_grosir_1.min' => 'Minimal Qty Grosir 1 harus minimal 2.',
            'min_qty_grosir_2.min' => 'Minimal Qty Grosir 2 harus minimal 2.',
            'min_qty_grosir_3.min' => 'Minimal Qty Grosir 3 harus minimal 2.',
            'promo_sampai.after_or_equal' => 'Tanggal selesai promo harus sama atau setelah tanggal mulai.',
        ]);

        $totalStok = (int) $this->stok_etalase + (int) $this->stok_gudang;

        $data = [
            'golongan_id' => $this->golongan_id,
            'kode_produk' => $this->kode_produk,
            'nama' => $this->nama,
            'satuan' => $this->satuan,
            'harga_beli' => (float) $this->harga_beli,
            'harga_retail' => (float) $this->harga_retail,
            'harga_grosir_1' => $this->harga_grosir_1 ? (float) $this->harga_grosir_1 : null,
            'min_qty_grosir_1' => $this->min_qty_grosir_1 ? (int) $this->min_qty_grosir_1 : null,
            'harga_grosir_2' => $this->harga_grosir_2 ? (float) $this->harga_grosir_2 : null,
            'min_qty_grosir_2' => $this->min_qty_grosir_2 ? (int) $this->min_qty_grosir_2 : null,
            'harga_grosir_3' => $this->harga_grosir_3 ? (float) $this->harga_grosir_3 : null,
            'min_qty_grosir_3' => $this->min_qty_grosir_3 ? (int) $this->min_qty_grosir_3 : null,
            'diskon' => (float) $this->diskon,
            'promo_mulai' => filled($this->promo_mulai) ? $this->promo_mulai : null,
            'promo_sampai' => filled($this->promo_sampai) ? $this->promo_sampai : null,
            'stok_etalase' => (int) $this->stok_etalase,
            'stok_gudang' => (int) $this->stok_gudang,
            'stok' => $totalStok,
            'min_stok' => (int) $this->min_stok,
        ];

        if ($this->isEditing && $this->productId) {
            $product = Product::findOrFail($this->productId);
            $selisihStok = $totalStok - $product->stok;

            $repository->update($product, $data);

            if ($selisihStok !== 0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'jenis' => StockMovementType::Penyesuaian,
                    'jumlah' => $selisihStok,
                    'saldo_sesudah' => $totalStok,
                    'keterangan' => 'Penyesuaian stok saat edit data produk',
                ]);
            }

            return $product;
        }

        $product = $repository->create($data);

        StockMovement::create([
            'product_id' => $product->id,
            'jenis' => StockMovementType::Penyesuaian,
            'jumlah' => $totalStok,
            'saldo_sesudah' => $totalStok,
            'keterangan' => 'Saldo awal pendaftaran produk baru',
        ]);

        return $product;
    }

    public function render()
    {
        $golongans = Golongan::orderBy('kode_golongan')->get();

        $templateResults = collect();
        if (! $this->isEditing && $this->showNameSuggestions && strlen(trim($this->nama)) >= 2) {
            $q = trim($this->nama);
            $templateResults = Product::with('golongan')
                ->where('nama', 'like', "%{$q}%")
                ->orderByRaw('CASE WHEN nama LIKE ? THEN 0 ELSE 1 END, nama ASC', ["{$q}%"])
                ->limit(8)
                ->get();
        }

        $margin = 0;
        $hargaBeli = (float) ($this->harga_beli ?? 0);
        $hargaRetail = (float) ($this->harga_retail ?? 0);

        if ($hargaBeli > 0 && $hargaRetail > 0) {
            $margin = (($hargaRetail - $hargaBeli) / $hargaBeli) * 100;
        }

        $stokEtalase = (int) ($this->stok_etalase ?? 0);
        $stokGudang = (int) ($this->stok_gudang ?? 0);

        return view('livewire.admin.produk-form', [
            'golongans' => $golongans,
            'templateResults' => $templateResults,
            'margin' => round($margin, 1),
            'totalStokHitung' => $stokEtalase + $stokGudang,
        ]);
    }
}
