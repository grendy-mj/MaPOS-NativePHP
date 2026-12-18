<?php

namespace App\Livewire\Kasir;

use App\Models\Sale;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Riwayat Transaksi Kasir - MaPOS')]
class RiwayatPenjualan extends Component
{
    use WithPagination;

    public string $filterDate = '';

    public bool $showReceiptModal = false;

    public ?string $selectedSaleId = null;

    public function mount(): void
    {
        $this->filterDate = Carbon::today()->format('Y-m-d');
    }

    public function updatingFilterDate(): void
    {
        $this->resetPage();
    }

    public function setToday(): void
    {
        $this->filterDate = Carbon::today()->format('Y-m-d');
        $this->resetPage();
    }

    public function showReceipt(string $saleId): void
    {
        $sale = Sale::where('kasir_id', auth()->id())->find($saleId);
        if (! $sale) {
            return;
        }

        $this->selectedSaleId = $sale->id;
        $this->showReceiptModal = true;
    }

    public function closeReceiptModal(): void
    {
        $this->showReceiptModal = false;
        $this->selectedSaleId = null;
    }

    public function render()
    {
        $user = auth()->user();

        $baseQuery = Sale::query()->where('kasir_id', $user->id);

        if (! empty($this->filterDate)) {
            $date = Carbon::parse($this->filterDate);
            $baseQuery->whereBetween('waktu', [$date->copy()->startOfDay(), $date->copy()->endOfDay()]);
        }

        // Statistik shift kasir
        $summary = (clone $baseQuery)
            ->selectRaw('COALESCE(SUM(total), 0) as total_omzet, COUNT(*) as total_transaksi')
            ->first();
        $totalOmzet = (float) ($summary?->total_omzet ?? 0);
        $totalTransaksi = (int) ($summary?->total_transaksi ?? 0);

        $sales = (clone $baseQuery)
            ->with(['items.product', 'kasir', 'cashShift', 'customer'])
            ->latest('waktu')
            ->paginate(15);

        $selectedSale = null;
        if ($this->selectedSaleId) {
            $selectedSale = Sale::with(['items', 'kasir', 'cashShift', 'customer'])
                ->where('kasir_id', $user->id)
                ->find($this->selectedSaleId);
        }

        return view('livewire.kasir.riwayat-penjualan', [
            'sales' => $sales,
            'selectedSale' => $selectedSale,
            'totalOmzet' => $totalOmzet,
            'totalTransaksi' => $totalTransaksi,
        ]);
    }
}
