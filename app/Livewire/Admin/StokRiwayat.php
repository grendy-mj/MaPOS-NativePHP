<?php

namespace App\Livewire\Admin;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Buku Kartu Stok - MaPOS')]
class StokRiwayat extends Component
{
    use WithPagination;

    public string $search = '';

    #[Url(as: 'product')]
    public string $selectedProduct = '';

    public string $selectedJenis = '';

    public string $startDate = '';

    public string $endDate = '';

    public function mount(): void
    {
        // Default tanggal: 30 hari terakhir
        $this->startDate = now()->subDays(30)->format('Y-m-d');
        $this->endDate = now()->format('Y-m-d');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingSelectedProduct(): void
    {
        $this->resetPage();
    }

    public function updatingSelectedJenis(): void
    {
        $this->resetPage();
    }

    public function updatingStartDate(): void
    {
        $this->resetPage();
    }

    public function updatingEndDate(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->selectedProduct = '';
        $this->selectedJenis = '';
        $this->startDate = now()->subDays(30)->format('Y-m-d');
        $this->endDate = now()->format('Y-m-d');
        $this->resetPage();
    }

    public function render()
    {
        $baseQuery = StockMovement::query();

        // Filter nama/barcode produk/keterangan
        if (! empty($this->search)) {
            $baseQuery->where(function ($q) {
                $q->where('keterangan', 'like', "%{$this->search}%")
                    ->orWhereHas('product', function ($p) {
                        $p->where('nama', 'like', "%{$this->search}%")
                            ->orWhere('kode_produk', 'like', "%{$this->search}%");
                    });
            });
        }

        // Filter produk tertentu
        if (! empty($this->selectedProduct)) {
            $baseQuery->where('product_id', $this->selectedProduct);
        }

        // Filter jenis mutasi
        if (! empty($this->selectedJenis)) {
            $baseQuery->where('jenis', $this->selectedJenis);
        }

        // Filter rentang tanggal (range index-friendly)
        if (! empty($this->startDate)) {
            $baseQuery->where('created_at', '>=', Carbon::parse($this->startDate)->startOfDay());
        }
        if (! empty($this->endDate)) {
            $baseQuery->where('created_at', '<=', Carbon::parse($this->endDate)->endOfDay());
        }

        // Hitung total statistik mutasi dalam 1 query agregat
        $stats = (clone $baseQuery)
            ->selectRaw('COALESCE(SUM(CASE WHEN jumlah > 0 THEN jumlah ELSE 0 END), 0) as total_masuk')
            ->selectRaw('COALESCE(SUM(CASE WHEN jumlah < 0 THEN jumlah ELSE 0 END), 0) as total_keluar')
            ->selectRaw('COUNT(*) as total_records')
            ->first();

        $totalMasuk = (int) ($stats?->total_masuk ?? 0);
        $totalKeluar = (int) ($stats?->total_keluar ?? 0);
        $totalRecords = (int) ($stats?->total_records ?? 0);

        $movements = (clone $baseQuery)->with(['product.golongan'])->latest('created_at')->paginate(20);

        // List semua produk untuk dropdown filter
        $productList = Product::orderBy('nama')->select('id', 'nama', 'kode_produk')->get();

        return view('livewire.admin.stok-riwayat', [
            'movements' => $movements,
            'productList' => $productList,
            'totalMasuk' => $totalMasuk,
            'totalKeluar' => abs($totalKeluar),
            'totalRecords' => $totalRecords,
            'jenisList' => StockMovementType::cases(),
        ]);
    }
}
