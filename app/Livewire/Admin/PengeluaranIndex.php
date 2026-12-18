<?php

namespace App\Livewire\Admin;

use App\Enums\PengeluaranKategori;
use App\Models\CashShift;
use App\Models\Employee;
use App\Models\Pengeluaran;
use App\Models\StoreProfile;
use Carbon\Carbon;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Pengeluaran & Kasbon - MaPOS')]
class PengeluaranIndex extends Component
{
    use WithPagination;

    // Filter
    public string $filterKategori = '';

    public string $filterBulan = '';

    public string $search = '';

    // Modal Form State
    public bool $showCreateModal = false;

    public string $kategori = 'operasional';

    public string $selectedEmployeeId = '';

    public string $nama_karyawan = '';

    public $nominal = '';

    public string $keterangan = '';

    public string $waktu = '';

    public function mount(): void
    {
        $this->filterBulan = date('Y-m');
        $this->waktu = now()->format('Y-m-d\TH:i');
    }

    public function updatedFilterKategori(): void
    {
        $this->resetPage();
    }

    public function updatedFilterBulan(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(string $defaultKategori = 'operasional'): void
    {
        $this->resetValidation();
        $this->kategori = $defaultKategori;
        $this->selectedEmployeeId = '';
        $this->nama_karyawan = '';
        $this->nominal = '';
        $this->keterangan = '';
        $this->waktu = now()->format('Y-m-d\TH:i');
        $this->showCreateModal = true;
    }

    public function updatedSelectedEmployeeId(string $employeeId): void
    {
        if (! empty($employeeId)) {
            $emp = Employee::find($employeeId);
            if ($emp) {
                $this->nama_karyawan = $emp->nama;
            }
        }
    }

    public function save(): void
    {
        $this->validate([
            'kategori' => ['required', 'string', 'in:operasional,kasbon,gaji,lainnya'],
            'nama_karyawan' => [
                in_array($this->kategori, ['kasbon', 'gaji']) ? 'required' : 'nullable',
                'string',
                'max:100',
            ],
            'nominal' => ['required', 'numeric', 'min:500'],
            'keterangan' => ['required', 'string', 'max:255'],
            'waktu' => ['required', 'date'],
        ], [
            'nama_karyawan.required' => 'Nama karyawan wajib diisi untuk kasbon atau gaji.',
            'nominal.required' => 'Nominal pengeluaran wajib diisi.',
            'nominal.min' => 'Nominal minimal Rp 500.',
            'keterangan.required' => 'Keterangan pengeluaran wajib diisi.',
        ]);

        // Buat nomor referensi otomatis (EXP-... atau KSB-...)
        $prefix = $this->kategori === 'kasbon' ? 'KSB' : 'EXP';
        $branchPrefix = StoreProfile::transactionBranchPrefix();
        $dateCode = Carbon::parse($this->waktu)->format('Ymd');
        $refPrefix = ($branchPrefix ? "{$prefix}-{$branchPrefix}-" : "{$prefix}-")."{$dateCode}-";
        $last = Pengeluaran::withTrashed()
            ->where('no_referensi', 'like', "{$refPrefix}%")
            ->orderByRaw('LENGTH(no_referensi) DESC, no_referensi DESC')
            ->first();
        $nextNumber = $last ? ((int) substr($last->no_referensi, strlen($refPrefix))) + 1 : 1;
        $noRef = $refPrefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);

        $activeShift = CashShift::activeShift(auth()->id())->first();

        Pengeluaran::create([
            'no_referensi' => $noRef,
            'kategori' => $this->kategori,
            'nama_karyawan' => in_array($this->kategori, ['kasbon', 'gaji']) ? trim($this->nama_karyawan) : null,
            'employee_id' => (in_array($this->kategori, ['kasbon', 'gaji']) && filled($this->selectedEmployeeId)) ? $this->selectedEmployeeId : null,
            'nominal' => (float) $this->nominal,
            'keterangan' => trim($this->keterangan),
            'user_id' => auth()->id(),
            'cash_shift_id' => $activeShift?->id,
            'waktu' => Carbon::parse($this->waktu),
        ]);

        $this->showCreateModal = false;

        $label = $this->kategori === 'kasbon' ? 'Kasbon karyawan' : 'Pengeluaran biaya';
        Flux::toast(variant: 'success', text: "{$label} senilai Rp ".number_format((float) $this->nominal, 0, ',', '.').' berhasil dicatat.');
    }

    public function delete(string $id): void
    {
        $item = Pengeluaran::findOrFail($id);
        $item->delete();

        Flux::toast(variant: 'success', text: "Data pengeluaran [{$item->no_referensi}] berhasil dihapus.");
    }

    public function render()
    {
        $validMonth = preg_match('/^\d{4}-\d{2}$/', $this->filterBulan) === 1;

        // Query untuk tabel dengan filter
        $query = Pengeluaran::with('user')
            ->when($this->filterKategori, fn ($q) => $q->where('kategori', $this->filterKategori))
            ->when($validMonth, function ($q) {
                [$year, $month] = explode('-', $this->filterBulan, 2);
                $monthStart = Carbon::createFromDate((int) $year, (int) $month, 1);
                $q->whereBetween('waktu', [$monthStart->copy()->startOfDay(), $monthStart->copy()->endOfMonth()->endOfDay()]);
            })
            ->when($this->search, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('no_referensi', 'like', "%{$this->search}%")
                        ->orWhere('keterangan', 'like', "%{$this->search}%")
                        ->orWhere('nama_karyawan', 'like', "%{$this->search}%");
                });
            })
            ->orderBy('waktu', 'desc');

        $pengeluarans = $query->paginate(15);

        // Statistik ringkasan bulan yang dipilih
        $statsMonth = $validMonth ? $this->filterBulan : date('Y-m');
        [$selectedYear, $selectedMonth] = explode('-', $statsMonth, 2);
        $baseStats = Pengeluaran::whereBetween('waktu', [
            Carbon::createFromDate((int) $selectedYear, (int) $selectedMonth, 1)->startOfDay(),
            Carbon::createFromDate((int) $selectedYear, (int) $selectedMonth, 1)->endOfMonth()->endOfDay(),
        ]);

        $stats = $baseStats
            ->selectRaw('COALESCE(SUM(CASE WHEN kategori = ? THEN nominal ELSE 0 END), 0) as total_operasional', [PengeluaranKategori::Operasional->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN kategori = ? THEN nominal ELSE 0 END), 0) as total_kasbon', [PengeluaranKategori::Kasbon->value])
            ->selectRaw('COALESCE(SUM(nominal), 0) as total_semua')
            ->first();

        $totalOperasional = (float) ($stats?->total_operasional ?? 0);
        $totalKasbon = (float) ($stats?->total_kasbon ?? 0);
        $totalSemua = (float) ($stats?->total_semua ?? 0);

        return view('livewire.admin.pengeluaran-index', [
            'pengeluarans' => $pengeluarans,
            'kategoriList' => PengeluaranKategori::cases(),
            'employees' => Employee::where('status_aktif', true)->orderBy('nama')->get(),
            'totalOperasional' => $totalOperasional,
            'totalKasbon' => $totalKasbon,
            'totalSemua' => $totalSemua,
        ]);
    }
}
