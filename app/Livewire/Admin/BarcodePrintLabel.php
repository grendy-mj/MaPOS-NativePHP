<?php

namespace App\Livewire\Admin;

use App\Models\Golongan;
use App\Models\Product;
use App\Models\StoreProfile;
use App\Services\BarcodeService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Cetak Label Barcode Produk - MaPOS')]
class BarcodePrintLabel extends Component
{
    public string $search = '';

    public string $selectedGolongan = '';

    /**
     * Antrean produk yang akan dicetak labelnya:
     * id => ['id', 'kode_produk', 'nama', 'harga_retail', 'copies', 'svg']
     *
     * @var array<string, array{id: string, kode_produk: string, nama: string, harga_retail: float, copies: int, svg: string}>
     */
    public array $printQueue = [];

    // Pengaturan Tampilan Label
    public string $labelFormat = 'grid3'; // 'grid3' (3 kolom), 'grid2' (2 kolom), 'thermal' (1 kolom roll)

    public bool $showPrice = true;

    public bool $showStoreName = true;

    public string $storeName = 'MaPOS MART';

    public function mount(BarcodeService $service, ?string $product_id = null): void
    {
        $this->storeName = StoreProfile::getProfile()->nama_toko;

        $productId = $product_id ?? request()->query('product_id');
        $code = trim((string) request()->query('code', ''));

        if ($productId) {
            $this->addToQueue($productId, $service);
        } elseif ($code !== '') {
            $product = Product::where('kode_produk', $code)->first();
            if ($product) {
                $this->addToQueue($product->id, $service);
            } else {
                $key = 'custom_'.md5($code);
                $this->printQueue[$key] = [
                    'id' => $key,
                    'kode_produk' => $code,
                    'nama' => 'Barcode: '.$code,
                    'harga_retail' => 0,
                    'copies' => 5,
                ];
                try {
                    Flux::toast(variant: 'success', text: "Barcode [{$code}] ditambahkan ke antrean cetak.");
                } catch (\Throwable) {
                }
            }
        }
    }

    public function addToQueue(string $productId, BarcodeService $service): void
    {
        $product = Product::find($productId);
        if (! $product) {
            return;
        }

        if (isset($this->printQueue[$productId])) {
            $this->printQueue[$productId]['copies'] = min(100, $this->printQueue[$productId]['copies'] + 1);
        } else {
            $this->printQueue[$productId] = [
                'id' => $productId,
                'kode_produk' => $product->kode_produk,
                'nama' => $product->nama,
                'harga_retail' => (float) $product->harga_retail,
                'copies' => 5, // default 5 lembar label
            ];
        }

        try {
            Flux::toast(variant: 'success', text: "Produk [{$product->nama}] ditambahkan ke antrean cetak.");
        } catch (\Throwable) {
            // Silently continue if running in non-HTTP context
        }
    }

    public function addAllFiltered(BarcodeService $service): void
    {
        $products = $this->filteredProductsQuery()->limit(30)->get();
        $added = 0;

        foreach ($products as $product) {
            if (! isset($this->printQueue[$product->id])) {
                $this->printQueue[$product->id] = [
                    'id' => $product->id,
                    'kode_produk' => $product->kode_produk,
                    'nama' => $product->nama,
                    'harga_retail' => (float) $product->harga_retail,
                    'copies' => 3,
                ];
                $added++;
            }
        }

        try {
            Flux::toast(variant: 'success', text: "{$added} produk ditambahkan ke antrean cetak.");
        } catch (\Throwable) {
            // Silently continue
        }
    }

    public function removeFromQueue(string $productId): void
    {
        unset($this->printQueue[$productId]);
    }

    public function clearQueue(): void
    {
        $this->printQueue = [];
    }

    public function updateCopies(string $productId, int $copies): void
    {
        if (isset($this->printQueue[$productId])) {
            $this->printQueue[$productId]['copies'] = max(1, min(100, $copies));
        }
    }

    public function updatedPrintQueue(mixed $value, string $key): void
    {
        if (str_ends_with($key, '.copies')) {
            $id = substr($key, 0, -strlen('.copies'));
            if (isset($this->printQueue[$id])) {
                $this->printQueue[$id]['copies'] = max(1, min(100, (int) $value));
            }
        }
    }

    /**
     * @return Builder<Product>
     */
    protected function filteredProductsQuery()
    {
        $search = trim($this->search);

        return Product::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('nama', 'like', "%{$search}%")
                        ->orWhere('kode_produk', 'like', "%{$search}%");
                });
            })
            ->when($this->selectedGolongan, fn ($q, $g) => $q->where('golongan_id', $g))
            ->orderBy('nama');
    }

    public function render(BarcodeService $service)
    {
        $golongans = Golongan::orderBy('kode_golongan')->get();

        $availableProducts = $this->filteredProductsQuery()
            ->limit(30)
            ->get();

        // Hitung total stiker & render SVG sekali per produk unik (di luar Livewire state)
        $totalStickers = 0;
        $svgMap = [];
        foreach ($this->printQueue as $id => $item) {
            $totalStickers += max(1, (int) ($item['copies'] ?? 1));
            try {
                $svgMap[$id] = $item['svg'] ?? $service->renderSvg((string) ($item['kode_produk'] ?? ''), 2, 45);
            } catch (\Throwable) {
                $svgMap[$id] = '';
            }
        }

        return view('livewire.admin.barcode-print-label', [
            'golongans' => $golongans,
            'availableProducts' => $availableProducts,
            'totalStickers' => $totalStickers,
            'svgMap' => $svgMap,
        ]);
    }
}
