<?php

namespace App\Livewire\Admin;

use App\Models\Customer;
use App\Models\Golongan;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Admin Dashboard - MaPOS')]
class Dashboard extends Component
{
    public function render()
    {
        $productStats = Product::query()
            ->selectRaw('COUNT(*) as total_produk')
            ->selectRaw('SUM(CASE WHEN stok <= min_stok THEN 1 ELSE 0 END) as stok_menipis')
            ->selectRaw('COALESCE(SUM(stok * harga_beli), 0) as total_nilai_aset')
            ->first();

        $totalProduk = (int) ($productStats?->total_produk ?? 0);
        $totalGolongan = Golongan::count();
        $stokMenipisCount = (int) ($productStats?->stok_menipis ?? 0);
        $totalNilaiAset = (float) ($productStats?->total_nilai_aset ?? 0);
        $totalPiutangPelanggan = (float) Customer::sum('piutang_berjalan');
        $totalHutangSupplier = (float) Purchase::where('status_pembayaran', 'hutang')
            ->selectRaw('COALESCE(SUM(total - dibayar), 0) as sisa')
            ->value('sisa');

        $lowStockProducts = Product::with('golongan')
            ->whereColumn('stok', '<=', 'min_stok')
            ->orderBy('stok', 'asc')
            ->limit(5)
            ->get();

        $recentMovements = StockMovement::with('product')
            ->latest()
            ->limit(5)
            ->get();

        return view('livewire.admin.dashboard', [
            'totalProduk' => $totalProduk,
            'totalGolongan' => $totalGolongan,
            'stokMenipisCount' => $stokMenipisCount,
            'totalNilaiAset' => $totalNilaiAset,
            'totalPiutangPelanggan' => $totalPiutangPelanggan,
            'totalHutangSupplier' => $totalHutangSupplier,
            'lowStockProducts' => $lowStockProducts,
            'recentMovements' => $recentMovements,
        ]);
    }
}
