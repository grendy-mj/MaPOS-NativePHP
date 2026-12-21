<?php

namespace App\Livewire\Kasir;

use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StoreProfile;
use App\Services\EscPosReceiptService;
use App\Services\MidtransService;
use App\Services\QrisService;
use App\Services\SaleService;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Kasir POS - MaPOS')]
class PosIndex extends Component
{
    // Shift Laci Kasir (Cash Drawer Settlement)
    #[Locked]
    public ?string $activeShiftId = null;

    public ?string $selectedShiftEmployeeId = null;

    public string $namaPetugasInput = '';

    public $saldoAwalInput = 100000;

    public bool $showOpenShiftModal = false;

    public bool $showCloseShiftModal = false;

    public $saldoFisikInput = 0;

    public string $catatanShift = '';

    public bool $showShiftReceiptModal = false;

    #[Locked]
    public ?string $lastClosedShiftId = null;

    // Input Barcode Scanner (Autofocus)
    public string $barcodeInput = '';

    /**
     * Keranjang belanja kasir:
     * [product_id => ['product_id', 'kode_produk', 'nama', 'satuan', 'harga_satuan', 'diskon', 'qty', 'subtotal', 'stok_max']]
     *
     * @var array<string, array{product_id: string, kode_produk: string, nama: string, satuan: string, harga_satuan: float, diskon: float, qty: int, subtotal: float, stok_max: int}>
     */
    public array $cart = [];

    #[Locked]
    public float $subtotal = 0;

    #[Locked]
    public float $totalDiskon = 0;

    #[Locked]
    public float $grandTotal = 0;

    // Member & Poin Loyalitas
    public ?string $selectedCustomerId = null;

    public string $customerSearch = '';

    public bool $usePoints = false;

    #[Locked]
    public int $poinDipakai = 0;

    #[Locked]
    public float $potonganPoin = 0;

    public string $receiptPrintMode = 'struk';

    // Modal Pembayaran
    public bool $showPaymentModal = false;

    public string $paymentMethod = 'cash';

    public $nominalBayar = 0;

    #[Locked]
    public float $kembalian = 0;

    // Midtrans QRIS Sandbox / Core API
    public ?string $midtransOrderId = null;

    public ?string $midtransQrUrl = null;

    public ?string $midtransQrString = null;

    public string $midtransStatus = '';

    public string $paymentReference = '';

    // Modal Struk / Cetak
    public bool $showReceiptModal = false;

    #[Locked]
    public ?string $lastSaleId = null;

    // Modal Pencarian Manual Barang
    public bool $showSearchModal = false;

    public string $searchKeyword = '';

    public function mount(): void
    {
        $this->calculateTotals();
        $this->loadActiveShift();
    }

    public function loadActiveShift(): void
    {
        $shift = CashShift::where('user_id', auth()->id())
            ->where('status', 'open')
            ->latest('waktu_buka')
            ->first();

        if ($shift) {
            $this->activeShiftId = $shift->id;
        }
    }

    /**
     * Resolve fixed shift identity for non-admin kasir accounts.
     *
     * @return array{employee_id: ?string, nama_petugas: string}
     */
    protected function resolveOwnShiftIdentity(): array
    {
        $user = auth()->user();
        $linkedEmployee = Employee::where('user_id', $user?->id)
            ->where('status_aktif', true)
            ->first();

        return [
            'employee_id' => $linkedEmployee?->id,
            'nama_petugas' => $linkedEmployee?->nama ?: (string) ($user?->name ?? 'Kasir'),
        ];
    }

    public function openShiftModal(): void
    {
        $this->resetValidation();

        if (! auth()->user()?->isAdmin()) {
            $identity = $this->resolveOwnShiftIdentity();
            $this->selectedShiftEmployeeId = $identity['employee_id'];
            $this->namaPetugasInput = $identity['nama_petugas'];
        } else {
            $linkedEmployee = Employee::where('user_id', auth()->id())
                ->where('status_aktif', true)
                ->first();

            $this->selectedShiftEmployeeId = $linkedEmployee?->id;
            $this->namaPetugasInput = $linkedEmployee?->nama ?? '';
        }

        $this->catatanShift = '';
        $this->showOpenShiftModal = true;
    }

    public function updatedSelectedShiftEmployeeId(?string $value): void
    {
        if (! auth()->user()?->isAdmin()) {
            $identity = $this->resolveOwnShiftIdentity();
            $this->selectedShiftEmployeeId = $identity['employee_id'];
            $this->namaPetugasInput = $identity['nama_petugas'];

            return;
        }

        if (blank($value)) {
            $this->namaPetugasInput = '';

            return;
        }

        $employee = Employee::find($value);
        if ($employee) {
            $this->namaPetugasInput = $employee->nama;
        }
    }

    public function openShift(): void
    {
        $existingShift = CashShift::where('user_id', auth()->id())
            ->where('status', 'open')
            ->first();

        if ($existingShift) {
            $this->activeShiftId = $existingShift->id;
            $this->showOpenShiftModal = false;

            try {
                Flux::toast(variant: 'warning', text: 'Anda sudah memiliki shift kasir yang sedang aktif.');
            } catch (\Throwable) {
            }

            return;
        }

        if (! auth()->user()?->isAdmin()) {
            $identity = $this->resolveOwnShiftIdentity();
            $this->selectedShiftEmployeeId = $identity['employee_id'];
            $this->namaPetugasInput = $identity['nama_petugas'];
        }

        $this->validate([
            'selectedShiftEmployeeId' => ['nullable', 'exists:employees,id'],
            'namaPetugasInput' => ['required', 'string', 'min:2', 'max:100'],
            'saldoAwalInput' => ['required', 'numeric', 'min:0'],
        ], [
            'namaPetugasInput.required' => 'Nama pegawai yang mengisi shift wajib diisi.',
            'namaPetugasInput.min' => 'Nama pegawai minimal 2 karakter.',
            'saldoAwalInput.required' => 'Modal awal laci wajib diisi.',
            'saldoAwalInput.min' => 'Modal awal laci tidak boleh negatif.',
        ]);

        $saldoAwal = max(0, (float) $this->saldoAwalInput);
        $namaPetugas = trim($this->namaPetugasInput);

        $shift = CashShift::create([
            'user_id' => auth()->id(),
            'employee_id' => filled($this->selectedShiftEmployeeId) ? $this->selectedShiftEmployeeId : null,
            'nama_petugas' => $namaPetugas,
            'waktu_buka' => now(),
            'saldo_awal' => $saldoAwal,
            'saldo_akhir_sistem' => $saldoAwal,
            'status' => 'open',
            'catatan' => filled($this->catatanShift) ? trim($this->catatanShift) : null,
        ]);

        $this->activeShiftId = $shift->id;
        $this->selectedShiftEmployeeId = null;
        $this->namaPetugasInput = '';
        $this->catatanShift = '';
        $this->showOpenShiftModal = false;

        try {
            Flux::toast(variant: 'success', text: "Shift [{$namaPetugas}] dibuka dengan modal Rp ".number_format($saldoAwal, 0, ',', '.'));
        } catch (\Throwable) {
        }
    }

    public function setSaldoAwalPreset(float $amount): void
    {
        $this->saldoAwalInput = $amount;
    }

    public function confirmCloseShift(): void
    {
        if (! $this->activeShiftId) {
            return;
        }

        $shift = CashShift::with(['sales', 'pengeluarans', 'saleReturns'])
            ->where('user_id', auth()->id())
            ->find($this->activeShiftId);
        if ($shift) {
            $this->saldoFisikInput = $shift->saldo_saat_ini;
            $this->catatanShift = '';
            $this->showCloseShiftModal = true;
        }
    }

    public function closeShift(): void
    {
        if (! $this->activeShiftId) {
            return;
        }

        $this->validate([
            'saldoFisikInput' => ['required', 'numeric', 'min:0'],
        ], [
            'saldoFisikInput.required' => 'Saldo fisik laci wajib diisi.',
            'saldoFisikInput.numeric' => 'Saldo fisik laci harus berupa angka.',
            'saldoFisikInput.min' => 'Saldo fisik laci tidak boleh negatif.',
        ]);

        $shift = CashShift::with(['sales', 'pengeluarans', 'saleReturns'])
            ->where('user_id', auth()->id())
            ->findOrFail($this->activeShiftId);

        if ($shift->status !== 'open') {
            $this->activeShiftId = null;
            $this->showCloseShiftModal = false;

            return;
        }

        $saldoSistem = (float) $shift->saldo_saat_ini;
        $saldoFisik = max(0, (float) $this->saldoFisikInput);
        $selisih = $saldoFisik - $saldoSistem;

        $shift->update([
            'waktu_tutup' => now(),
            'saldo_akhir_sistem' => $saldoSistem,
            'saldo_akhir_fisik' => $saldoFisik,
            'selisih' => $selisih,
            'status' => 'closed',
            'catatan' => $this->catatanShift,
        ]);

        $this->lastClosedShiftId = $shift->id;
        $this->activeShiftId = null;
        $this->showCloseShiftModal = false;
        $this->showShiftReceiptModal = true;

        try {
            Flux::toast(variant: 'success', text: 'Shift kasir berhasil ditutup dan direkap!');
        } catch (\Throwable) {
        }
    }

    public function closeShiftReceiptModal(): void
    {
        $this->showShiftReceiptModal = false;
        $this->lastClosedShiftId = null;
    }

    public function scanBarcode(SaleService $saleService): void
    {
        $barcode = trim($this->barcodeInput);
        if (empty($barcode)) {
            return;
        }

        $product = $saleService->findProductByBarcode($barcode);

        if (! $product) {
            try {
                Flux::toast(
                    variant: 'danger',
                    text: "Produk dengan barcode [{$barcode}] tidak terdaftar!"
                );
            } catch (\Throwable) {
            }
            $this->barcodeInput = '';

            return;
        }

        $this->addProductToCart($product);
        $this->barcodeInput = '';
    }

    public function addProductToCart(Product $product, int $addQty = 1): void
    {
        $id = $product->id;
        $currentQty = isset($this->cart[$id]) ? $this->cart[$id]['qty'] : 0;
        $targetQty = $currentQty + $addQty;

        if ($targetQty > $product->stok) {
            try {
                Flux::toast(
                    variant: 'danger',
                    text: "Stok tidak mencukupi untuk [{$product->nama}]. Stok tersedia: {$product->stok} {$product->satuan}."
                );
            } catch (\Throwable) {
            }

            return;
        }

        $pricing = $product->resolveUnitPriceForQty($targetQty);
        $hargaSatuan = $pricing['harga'];
        $diskonPersen = $product->resolveEffectiveDiscount();
        $hargaSetelahDiskon = $hargaSatuan - ($hargaSatuan * ($diskonPersen / 100));

        $this->cart[$id] = [
            'product_id' => $product->id,
            'kode_produk' => $product->kode_produk,
            'nama' => $product->nama,
            'satuan' => $product->satuan,
            'harga_satuan' => $hargaSatuan,
            'tier_harga' => $pricing['tier'],
            'diskon' => $diskonPersen,
            'qty' => $targetQty,
            'subtotal' => $hargaSetelahDiskon * $targetQty,
            'stok_max' => $product->stok,
        ];

        $this->calculateTotals();
    }

    public function updateQty(string $productId, mixed $newQty): void
    {
        if (! isset($this->cart[$productId])) {
            return;
        }

        $newQty = trim((string) $newQty) === '' ? 0 : (int) $newQty;

        if ($newQty <= 0) {
            $this->removeItem($productId);

            return;
        }

        $product = Product::find($productId);
        if ($product && $newQty > $product->stok) {
            try {
                Flux::toast(
                    variant: 'danger',
                    text: "Stok tidak mencukupi untuk [{$product->nama}]. Maksimal: {$product->stok} {$product->satuan}."
                );
            } catch (\Throwable) {
            }
            $newQty = $product->stok;
        }

        $item = $this->cart[$productId];
        if ($product) {
            $pricing = $product->resolveUnitPriceForQty($newQty);
            $hargaSatuan = $pricing['harga'];
            $tierHarga = $pricing['tier'];
            $diskonPersen = $product->resolveEffectiveDiscount();
        } else {
            $this->removeItem($productId);

            return;
        }

        $hargaSetelahDiskon = $hargaSatuan - ($hargaSatuan * ($diskonPersen / 100));

        $this->cart[$productId]['harga_satuan'] = $hargaSatuan;
        $this->cart[$productId]['tier_harga'] = $tierHarga;
        $this->cart[$productId]['diskon'] = $diskonPersen;
        $this->cart[$productId]['qty'] = $newQty;
        $this->cart[$productId]['subtotal'] = $hargaSetelahDiskon * $newQty;

        $this->calculateTotals();
    }

    public function removeItem(string $productId): void
    {
        unset($this->cart[$productId]);
        $this->calculateTotals();
    }

    public function selectProduct(string $productId): void
    {
        $product = Product::find($productId);
        if ($product) {
            $this->addProductToCart($product);
            $this->showSearchModal = false;
            $this->searchKeyword = '';
        }
    }

    public function incrementQty(string $productId): void
    {
        if (isset($this->cart[$productId])) {
            $this->updateQty($productId, $this->cart[$productId]['qty'] + 1);
        }
    }

    public function decrementQty(string $productId): void
    {
        if (isset($this->cart[$productId])) {
            $this->updateQty($productId, $this->cart[$productId]['qty'] - 1);
        }
    }

    public function openSearchModal(): void
    {
        $this->searchKeyword = '';
        $this->showSearchModal = true;
    }

    public function closeSearchModal(): void
    {
        $this->showSearchModal = false;
        $this->searchKeyword = '';
    }

    public function closePaymentModal(): void
    {
        $this->showPaymentModal = false;
        $this->resetMidtransState();
    }

    public function resetMidtransState(): void
    {
        $this->midtransOrderId = null;
        $this->midtransQrUrl = null;
        $this->midtransQrString = null;
        $this->midtransStatus = '';
        $this->paymentReference = '';
    }

    public function generateMidtransQris(MidtransService $midtrans): void
    {
        if (empty($this->cart) || $this->grandTotal <= 0) {
            return;
        }

        $orderId = 'POS-'.now()->format('YmdHis').'-'.strtoupper(Str::random(4));
        $result = $midtrans->createQrisCharge($orderId, (int) round($this->grandTotal));

        if (! $result['success']) {
            try {
                Flux::toast(variant: 'danger', text: $result['message']);
            } catch (\Throwable) {
            }

            return;
        }

        $this->midtransOrderId = $result['order_id'];
        $this->midtransQrUrl = $result['qr_url'];
        $this->midtransQrString = $result['qr_string'];
        $this->midtransStatus = $result['status'];
    }

    public function updatedShowPaymentModal(bool $value): void
    {
        if (! $value) {
            $this->resetMidtransState();
        }
    }

    public function checkMidtransStatus(MidtransService $midtrans, SaleService $saleService): void
    {
        if (! $this->showPaymentModal || ! $this->midtransOrderId || $this->midtransStatus !== 'pending') {
            return;
        }

        $result = $midtrans->checkStatus($this->midtransOrderId);
        if (! $result['success']) {
            return;
        }

        $this->midtransStatus = $result['status'];

        if ($result['is_paid']) {
            $this->paymentMethod = 'qris';
            $this->nominalBayar = $this->grandTotal;
            $this->kembalian = 0;
            $this->processTransaction($saleService);
        } elseif ($result['is_failed']) {
            try {
                Flux::toast(variant: 'warning', text: "QRIS {$this->midtransOrderId} dibatalkan / kedaluwarsa ({$result['status']}).");
            } catch (\Throwable) {
            }
        }
    }

    public function cancelMidtransQris(MidtransService $midtrans): void
    {
        if ($this->midtransOrderId) {
            $midtrans->cancelTransaction($this->midtransOrderId);
        }
        $this->resetMidtransState();
    }

    public function closeReceiptModal(): void
    {
        $this->showReceiptModal = false;
        $this->lastSaleId = null;
    }

    public function printEscPosReceipt(EscPosReceiptService $escPos, ?string $paperWidth = null): void
    {
        if (! $this->lastSaleId) {
            return;
        }

        $sale = Sale::with(['items', 'kasir', 'cashShift', 'customer'])->find($this->lastSaleId);
        if (! $sale) {
            return;
        }

        $profile = StoreProfile::getProfile();
        if (blank($profile->escpos_printer_name)) {
            try {
                Flux::toast(variant: 'warning', text: 'Nama share printer USB belum diatur di Profil Toko. Gunakan Print Standard.');
            } catch (\Throwable) {
            }

            return;
        }

        $width = in_array($paperWidth, ['58mm', '80mm'], true) ? $paperWidth : $profile->ukuran_kertas;

        try {
            $bytes = $escPos->buildSaleReceipt($sale, $profile, $width);
            $escPos->sendRaw($bytes, (string) $profile->escpos_printer_name);

            try {
                Flux::toast(variant: 'success', text: "Struk {$sale->no_transaksi} dikirim ke printer ESC/POS [{$profile->escpos_printer_name}].");
            } catch (\Throwable) {
            }
        } catch (\Throwable $e) {
            try {
                Flux::toast(variant: 'danger', text: $e->getMessage());
            } catch (\Throwable) {
            }
        }
    }

    public function selectCustomer(string $customerId): void
    {
        $customer = Customer::find($customerId);
        if ($customer) {
            $this->selectedCustomerId = $customer->id;
            $this->customerSearch = '';
            $this->usePoints = false;
            $this->calculateTotals();
        }
    }

    public function clearCustomer(): void
    {
        $this->selectedCustomerId = null;
        $this->customerSearch = '';
        $this->usePoints = false;
        $this->poinDipakai = 0;
        $this->potonganPoin = 0;
        $this->calculateTotals();
    }

    public function updatedUsePoints(): void
    {
        $this->calculateTotals();
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->usePoints = false;
        $this->poinDipakai = 0;
        $this->potonganPoin = 0;
        $this->calculateTotals();
    }

    public function calculateTotals(): void
    {
        $subtotal = 0;
        $totalDiskon = 0;

        foreach ($this->cart as $item) {
            $kotor = $item['harga_satuan'] * $item['qty'];
            $diskonItem = $kotor * ($item['diskon'] / 100);

            $subtotal += $kotor;
            $totalDiskon += $diskonItem;
        }

        $this->subtotal = $subtotal;
        $this->totalDiskon = $totalDiskon;
        $rawTotal = max(0, $subtotal - $totalDiskon);

        $this->poinDipakai = 0;
        $this->potonganPoin = 0;

        if ($this->usePoints && $this->selectedCustomerId && $rawTotal > 0) {
            $customer = Customer::find($this->selectedCustomerId);
            if ($customer && $customer->poin > 0) {
                $maxPotongan = $customer->poin * 100;
                $potongan = min($rawTotal, $maxPotongan);
                $this->poinDipakai = (int) floor($potongan / 100);
                $this->potonganPoin = (float) ($this->poinDipakai * 100);
            }
        }

        $this->grandTotal = max(0, $rawTotal - $this->potonganPoin);

        $this->updateKembalian();
    }

    public function openPayment(): void
    {
        if (empty($this->cart)) {
            try {
                Flux::toast(variant: 'warning', text: 'Keranjang belanja masih kosong.');
            } catch (\Throwable) {
            }

            return;
        }

        if (! $this->activeShiftId) {
            try {
                Flux::toast(variant: 'warning', text: 'Buka shift kasir terlebih dahulu sebelum memproses transaksi.');
            } catch (\Throwable) {
            }
            $this->openShiftModal();

            return;
        }

        $this->paymentMethod = 'cash';
        $this->nominalBayar = $this->grandTotal;
        $this->updateKembalian();
        $this->showPaymentModal = true;
    }

    public function updatedPaymentMethod(string $value): void
    {
        if ($value !== 'qris') {
            $this->resetMidtransState();
        }

        if (in_array($value, ['qris', 'transfer'], true)) {
            $this->nominalBayar = $this->grandTotal;
            $this->kembalian = 0;
        } elseif ($value === 'tempo') {
            $this->nominalBayar = 0;
            $this->kembalian = 0;
        } else {
            $this->nominalBayar = $this->grandTotal;
            $this->updateKembalian();
        }
    }

    public function setNominalBayar(float $amount): void
    {
        $this->nominalBayar = $amount;
        $this->updateKembalian();
    }

    public function updatedNominalBayar(): void
    {
        $this->updateKembalian();
    }

    public function updateKembalian(): void
    {
        if ($this->paymentMethod !== 'cash') {
            $this->kembalian = 0;

            return;
        }

        $bayar = (float) $this->nominalBayar;
        $this->kembalian = max(0, $bayar - $this->grandTotal);
    }

    public function processTransaction(SaleService $saleService): void
    {
        $activeShift = $this->activeShiftId
            ? CashShift::where('id', $this->activeShiftId)
                ->where('user_id', auth()->id())
                ->where('status', 'open')
                ->first()
            : null;

        if (! $activeShift) {
            $this->activeShiftId = null;
            try {
                Flux::toast(variant: 'danger', text: 'Shift kasir belum dibuka. Buka shift terlebih dahulu sebelum memproses transaksi.');
            } catch (\Throwable) {
            }

            return;
        }

        $this->calculateTotals();
        $bayar = (float) $this->nominalBayar;

        if ($this->paymentMethod === 'cash' && $bayar < $this->grandTotal) {
            try {
                Flux::toast(variant: 'danger', text: 'Uang pembayaran kurang dari total tagihan.');
            } catch (\Throwable) {
            }

            return;
        }

        if ($this->paymentMethod === 'cash') {
            $kembalian = max(0.0, round($bayar - $this->grandTotal, 2));
            $this->kembalian = $kembalian;
            $availableChange = max(0.0, round((float) $activeShift->saldo_saat_ini, 2));

            if ($kembalian > 0 && $kembalian > $availableChange) {
                $formattedChange = number_format($kembalian, 0, ',', '.');
                $formattedDrawer = number_format($availableChange, 0, ',', '.');
                try {
                    Flux::toast(variant: 'danger', text: "Uang kembalian (Rp {$formattedChange}) melebihi kas laci tersedia (Rp {$formattedDrawer}). Gunakan Uang Pas atau nominal yang sesuai.");
                } catch (\Throwable) {
                }

                return;
            }
        }

        if ($this->paymentMethod === 'tempo' && ! $this->selectedCustomerId) {
            try {
                Flux::toast(variant: 'danger', text: 'Pilih member pelanggan terlebih dahulu untuk pembayaran Bon / Tempo.');
            } catch (\Throwable) {
            }

            return;
        }

        try {
            $sale = $saleService->processSale(
                auth()->user(),
                $this->cart,
                $this->grandTotal,
                $bayar,
                $this->kembalian,
                $this->activeShiftId,
                $this->paymentMethod,
                $this->selectedCustomerId,
                $this->poinDipakai,
                $this->potonganPoin,
                [],
                filled($this->paymentReference) ? trim($this->paymentReference) : null
            );

            $this->lastSaleId = $sale->id;
            $this->receiptPrintMode = 'struk';
            $this->clearCart();
            $this->clearCustomer();
            $this->resetMidtransState();
            $this->showPaymentModal = false;
            $this->showReceiptModal = true;

            Flux::toast(variant: 'success', text: "Transaksi {$sale->no_transaksi} berhasil disimpan!");
        } catch (\Throwable $e) {
            try {
                Flux::toast(variant: 'danger', text: 'Gagal memproses transaksi: '.$e->getMessage());
            } catch (\Throwable) {
            }
        }
    }

    public function render()
    {
        $isAdmin = (bool) auth()->user()?->isAdmin();

        $lastSale = null;
        if ($this->lastSaleId) {
            $lastSale = Sale::with(['items', 'kasir', 'cashShift', 'customer'])
                ->when(! $isAdmin, fn ($q) => $q->where('kasir_id', auth()->id()))
                ->find($this->lastSaleId);
        }

        $selectedCustomer = null;
        if ($this->selectedCustomerId) {
            $selectedCustomer = Customer::find($this->selectedCustomerId);
        }

        $customerResults = collect();
        if (strlen(trim($this->customerSearch)) >= 2) {
            $cq = trim($this->customerSearch);
            $customerResults = Customer::where(function ($q) use ($cq): void {
                $q->where('nama', 'like', "%{$cq}%")
                    ->orWhere('kode_member', 'like', "%{$cq}%")
                    ->orWhere('telepon', 'like', "%{$cq}%");
            })
                ->limit(6)
                ->get();
        }

        $activeShift = null;
        if ($this->activeShiftId) {
            $activeShift = CashShift::with('user')
                ->where('user_id', auth()->id())
                ->where('status', 'open')
                ->find($this->activeShiftId);

            if (! $activeShift) {
                $this->activeShiftId = null;
            }
        }

        $lastClosedShift = null;
        if ($this->showShiftReceiptModal && $this->lastClosedShiftId) {
            $lastClosedShift = CashShift::with(['user', 'sales', 'pengeluarans', 'saleReturns'])
                ->when(! $isAdmin, fn ($q) => $q->where('user_id', auth()->id()))
                ->find($this->lastClosedShiftId);
        }

        $saldoAwal = $activeShift ? $activeShift->saldo_awal : 0;
        $totalPenjualanShift = $activeShift ? $activeShift->total_penjualan : 0;
        $totalPengeluaranShift = $activeShift ? $activeShift->total_pengeluaran : 0;
        $saldoKasSaatIni = $activeShift ? ((float) $saldoAwal + $totalPenjualanShift - $totalPengeluaranShift) : 0;

        $searchResults = [];
        if ($this->showSearchModal && ! empty($this->searchKeyword)) {
            $kw = $this->searchKeyword;
            $searchResults = Product::where(function ($q) use ($kw): void {
                $q->where('nama', 'like', "%{$kw}%")
                    ->orWhere('kode_produk', 'like', "%{$kw}%");
            })
                ->limit(10)
                ->get();
        }

        // Quick Products (8 produk populer untuk klik cepat kasir)
        $quickProducts = Product::where('stok', '>', 0)
            ->orderBy('nama')
            ->limit(8)
            ->get();

        $activeEmployees = ($isAdmin && $this->showOpenShiftModal)
            ? Employee::with('jabatan')
                ->where('status_aktif', true)
                ->orderBy('nama')
                ->get()
            : collect();

        $manualQris = [
            'enabled' => false,
            'payload' => null,
            'merchant_name' => null,
            'is_static' => false,
            'fallback_used' => false,
        ];

        $storeProfile = StoreProfile::getProfile();
        if ($this->showPaymentModal && $this->paymentMethod === 'qris' && $storeProfile->qris_enabled && filled($storeProfile->qris_static_payload)) {
            $manualQris['enabled'] = true;
            $manualQris['merchant_name'] = $storeProfile->qris_merchant_name;
            $staticPayload = (string) $storeProfile->qris_static_payload;

            if ($storeProfile->qris_mode === 'manual_dynamic' && $this->grandTotal > 0) {
                try {
                    $manualQris['payload'] = app(QrisService::class)->generateDynamicQris($staticPayload, (int) round($this->grandTotal));
                } catch (\Throwable) {
                    $manualQris['payload'] = $staticPayload;
                    $manualQris['is_static'] = true;
                    $manualQris['fallback_used'] = true;
                }
            } else {
                $manualQris['payload'] = $staticPayload;
                $manualQris['is_static'] = true;
            }
        }

        return view('livewire.kasir.pos-index', [
            'lastSale' => $lastSale,
            'selectedCustomer' => $selectedCustomer,
            'customerResults' => $customerResults,
            'midtransConfigured' => app(MidtransService::class)->isConfigured(),
            'manualQris' => $manualQris,
            'isAdmin' => $isAdmin,
            'activeEmployees' => $activeEmployees,
            'activeShift' => $activeShift,
            'saldoAwal' => $saldoAwal,
            'totalPenjualanShift' => $totalPenjualanShift,
            'totalPengeluaranShift' => $totalPengeluaranShift,
            'saldoKasSaatIni' => $saldoKasSaatIni,
            'lastClosedShift' => $lastClosedShift,
            'searchResults' => $searchResults,
            'quickProducts' => $quickProducts,
        ]);
    }
}
