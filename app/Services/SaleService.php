<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Dropshipper;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\StoreProfile;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class SaleService
{
    /**
     * Generate nomor transaksi penjualan kasir unik harian.
     * Format: TRX-YYYYMMDD-0001
     */
    public function generateTransactionNumber(): string
    {
        $branchPrefix = StoreProfile::transactionBranchPrefix();
        $todayPrefix = ($branchPrefix ? "TRX-{$branchPrefix}-" : 'TRX-').Carbon::now()->format('Ymd').'-';

        $query = Sale::withTrashed()
            ->where('no_transaksi', 'like', "{$todayPrefix}%")
            ->orderByRaw('LENGTH(no_transaksi) DESC, no_transaksi DESC');

        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $lastSale = $query->first();

        if ($lastSale) {
            $lastNumber = (int) substr($lastSale->no_transaksi, strlen($todayPrefix));
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        return $todayPrefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Simpan transaksi penjualan kasir dan potong stok secara atomik dalam satu transaksi basis data.
     *
     * @param  array<string, array{product_id: string, kode_produk: string, nama: string, harga_satuan: float, qty: int, subtotal: float}>  $cartItems
     */
    public function processSale(
        User $kasir,
        array $cartItems,
        float $total,
        float $bayar,
        float $kembali,
        ?string $cashShiftId = null,
        string $metodePembayaran = 'cash',
        ?string $customerId = null,
        int $poinDipakai = 0,
        float $potonganPoin = 0,
        array $dropshipData = [],
        ?string $paymentReference = null
    ): Sale {
        if (empty($cartItems)) {
            throw new InvalidArgumentException('Keranjang belanja kasir tidak boleh kosong.');
        }

        if (! in_array($metodePembayaran, ['cash', 'qris', 'transfer', 'tempo'], true)) {
            throw new InvalidArgumentException('Metode pembayaran tidak valid.');
        }

        if ($bayar < 0) {
            throw new InvalidArgumentException('Nominal pembayaran tidak boleh negatif.');
        }

        if ($poinDipakai < 0) {
            throw new InvalidArgumentException('Jumlah poin yang ditukar tidak valid.');
        }

        if ($metodePembayaran === 'tempo' && empty($customerId)) {
            throw new InvalidArgumentException('Pembayaran Bon / Tempo wajib memilih pelanggan terdaftar.');
        }

        $attempts = 0;
        while ($attempts < 3) {
            try {
                return DB::transaction(function () use (
                    $kasir,
                    $cartItems,
                    $bayar,
                    $cashShiftId,
                    $metodePembayaran,
                    $customerId,
                    $poinDipakai,
                    $dropshipData,
                    $paymentReference
                ) {
                    if (! $cashShiftId) {
                        throw new InvalidArgumentException('Shift kasir belum dibuka. Buka shift terlebih dahulu sebelum memproses transaksi.');
                    }

                    /** @var CashShift|null $shift */
                    $shift = CashShift::where('id', $cashShiftId)
                        ->where('user_id', $kasir->id)
                        ->where('status', 'open')
                        ->lockForUpdate()
                        ->first();

                    if (! $shift) {
                        throw new InvalidArgumentException('Shift kasir tidak valid atau sudah ditutup. Silakan buka shift aktif.');
                    }

                    // Recompute prices, discounts, subtotals, and stock strictly from locked DB records.
                    $preparedLines = [];
                    $serverRawTotal = 0.0;
                    $requestedQtyByProduct = [];

                    foreach ($cartItems as $item) {
                        $productId = (string) ($item['product_id'] ?? '');
                        if ($productId === '') {
                            throw new InvalidArgumentException('Produk pada keranjang tidak valid.');
                        }

                        $qty = (int) ($item['qty'] ?? 0);
                        if ($qty <= 0) {
                            throw new InvalidArgumentException('Jumlah item belanja harus lebih dari 0.');
                        }

                        $requestedQtyByProduct[$productId] = ($requestedQtyByProduct[$productId] ?? 0) + $qty;
                    }

                    foreach ($requestedQtyByProduct as $productId => $qty) {
                        /** @var Product $product */
                        $product = Product::lockForUpdate()->findOrFail($productId);

                        if ($product->stok < $qty) {
                            throw new InvalidArgumentException("Stok tidak mencukupi untuk [{$product->nama}]. Stok tersedia: {$product->stok}, diminta: {$qty}.");
                        }

                        $pricing = $product->resolveUnitPriceForQty($qty);
                        $unitPrice = (float) $pricing['harga'];
                        $discountPercent = $product->resolveEffectiveDiscount();
                        $unitAfterDiscount = $unitPrice - ($unitPrice * ($discountPercent / 100));
                        $lineSubtotal = round($unitAfterDiscount * $qty, 2);

                        $serverRawTotal += $lineSubtotal;
                        $preparedLines[] = [
                            'product' => $product,
                            'qty' => $qty,
                            'harga_satuan' => $unitPrice,
                            'subtotal' => $lineSubtotal,
                        ];
                    }

                    if (! empty($dropshipData['is_dropship']) && ! empty($dropshipData['dropshipper_id']) && $serverRawTotal > 0) {
                        $dropshipper = Dropshipper::find($dropshipData['dropshipper_id']);
                        if ($dropshipper && (float) $dropshipper->diskon_khusus > 0) {
                            $dropshipDiscount = (float) round($serverRawTotal * ((float) $dropshipper->diskon_khusus / 100), 0);
                            $serverRawTotal = max(0.0, $serverRawTotal - $dropshipDiscount);
                        }
                    }

                    $noTransaksi = $this->generateTransactionNumber();

                    $customer = null;
                    $effectivePoinDipakai = 0;
                    $serverPotonganPoin = 0.0;

                    if ($customerId) {
                        /** @var Customer $customer */
                        $customer = Customer::lockForUpdate()->findOrFail($customerId);

                        if ($poinDipakai > 0 && $serverRawTotal > 0) {
                            if ($customer->poin < $poinDipakai) {
                                throw new InvalidArgumentException("Poin member tidak mencukupi (tersedia: {$customer->poin} poin).");
                            }

                            $maxPotongan = min($serverRawTotal, (float) ($poinDipakai * 100));
                            $effectivePoinDipakai = (int) floor($maxPotongan / 100);
                            $serverPotonganPoin = (float) ($effectivePoinDipakai * 100);
                            $customer->poin -= $effectivePoinDipakai;
                        }
                    }

                    $serverTotal = max(0.0, round($serverRawTotal - $serverPotonganPoin, 2));
                    $kembali = 0.0;

                    if ($metodePembayaran === 'cash') {
                        if ($bayar < $serverTotal) {
                            throw new InvalidArgumentException('Uang bayar kurang dari total belanja.');
                        }

                        $kembali = max(0.0, round($bayar - $serverTotal, 2));
                        $availableChange = max(0.0, round((float) $shift->saldo_saat_ini, 2));

                        if ($kembali > 0 && $kembali > $availableChange) {
                            $formattedChange = number_format($kembali, 0, ',', '.');
                            $formattedDrawer = number_format($availableChange, 0, ',', '.');
                            throw new InvalidArgumentException("Uang kembalian (Rp {$formattedChange}) melebihi kas tersedia di laci (Rp {$formattedDrawer}). Gunakan uang pas atau nominal dengan kembalian yang mencukupi.");
                        }
                    }

                    $statusPembayaran = 'lunas';
                    $sisaPiutang = 0.0;

                    if ($metodePembayaran === 'tempo') {
                        $statusPembayaran = 'piutang';
                        $sisaPiutang = $serverTotal;
                        $bayar = 0.0;
                        $kembali = 0.0;

                        if ($customer->limit_kredit <= 0 || ($customer->piutang_berjalan + $serverTotal) > $customer->limit_kredit) {
                            throw new InvalidArgumentException('Limit kredit pelanggan tidak mencukupi untuk transaksi bon/tempo ini.');
                        }

                        $customer->piutang_berjalan += $serverTotal;
                    } elseif (in_array($metodePembayaran, ['qris', 'transfer'], true)) {
                        $bayar = $serverTotal;
                        $kembali = 0.0;
                    }

                    $poinDidapat = ($customer && $statusPembayaran === 'lunas' && $serverTotal >= 10000)
                        ? (int) floor($serverTotal / 10000)
                        : 0;

                    if ($customer) {
                        $customer->poin += $poinDidapat;
                        $customer->save();
                    }

                    // 1. Buat record transaksi penjualan utama
                    $sale = Sale::create([
                        'no_transaksi' => $noTransaksi,
                        'kasir_id' => $kasir->id,
                        'cash_shift_id' => $cashShiftId,
                        'customer_id' => $customer?->id,
                        'waktu' => now(),
                        'total' => $serverTotal,
                        'bayar' => $bayar,
                        'kembali' => $kembali,
                        'metode_pembayaran' => $metodePembayaran,
                        'payment_reference' => $paymentReference,
                        'status_pembayaran' => $statusPembayaran,
                        'sisa_piutang' => $sisaPiutang,
                        'poin_didapat' => $poinDidapat,
                        'poin_dipakai' => $effectivePoinDipakai,
                        'potongan_poin' => $serverPotonganPoin,
                        'is_dropship' => (bool) ($dropshipData['is_dropship'] ?? false),
                        'dropshipper_id' => $dropshipData['dropshipper_id'] ?? null,
                        'dropship_penerima_nama' => $dropshipData['penerima_nama'] ?? null,
                        'dropship_penerima_telepon' => $dropshipData['penerima_telepon'] ?? null,
                        'dropship_penerima_alamat' => $dropshipData['penerima_alamat'] ?? null,
                    ]);

                    // 2. Potong stok, simpan item penjualan tervalidasi, dan catat pergerakan stok
                    foreach ($preparedLines as $line) {
                        /** @var Product $product */
                        $product = $line['product'];
                        $qty = $line['qty'];
                        $saldoSesudah = $product->stok - $qty;

                        // Kurangi stok etalase terlebih dahulu jika mencukupi, sisanya dari gudang
                        $stokEtalase = $product->stok_etalase;
                        $stokGudang = $product->stok_gudang;

                        if ($stokEtalase >= $qty) {
                            $stokEtalase -= $qty;
                        } else {
                            $sisaQty = $qty - $stokEtalase;
                            $stokEtalase = 0;
                            $stokGudang = max(0, $stokGudang - $sisaQty);
                        }

                        $product->update([
                            'stok_etalase' => $stokEtalase,
                            'stok_gudang' => $stokGudang,
                            'stok' => $saldoSesudah,
                        ]);

                        SaleItem::create([
                            'sale_id' => $sale->id,
                            'product_id' => $product->id,
                            'kode_produk' => $product->kode_produk,
                            'nama_produk' => $product->nama,
                            'qty' => $qty,
                            'harga_satuan' => $line['harga_satuan'],
                            'subtotal' => $line['subtotal'],
                        ]);

                        StockMovement::create([
                            'product_id' => $product->id,
                            'jenis' => StockMovementType::Penjualan,
                            'jumlah' => -$qty,
                            'saldo_sesudah' => $saldoSesudah,
                            'keterangan' => "Penjualan Kasir No. {$sale->no_transaksi}",
                            'referensi_id' => $sale->id,
                            'referensi_type' => Sale::class,
                        ]);
                    }

                    return $sale->load(['items.product', 'kasir', 'customer', 'cashShift', 'dropshipper']);
                });
            } catch (UniqueConstraintViolationException $e) {
                $attempts++;
                if ($attempts >= 3) {
                    throw $e;
                }
            }
        }

        throw new RuntimeException('Gagal memproses transaksi setelah beberapa percobaan.');
    }

    /**
     * Cari produk berdasarkan scan barcode dengan fallback penanganan barcode bermasalah:
     * Jika kode 13 digit berawalan 0 tidak ditemukan, coba cari tanpa angka 0 di depan (UPC-A terdeteksi sebagai EAN-13).
     */
    public function findProductByBarcode(string $barcode): ?Product
    {
        $barcode = trim($barcode);
        if (empty($barcode)) {
            return null;
        }

        // 1. Cari exact match
        $product = Product::where('kode_produk', $barcode)->first();
        if ($product) {
            return $product;
        }

        // 2. Fallback UPC-A (13 digit berawalan '0')
        if (strlen($barcode) === 13 && str_starts_with($barcode, '0')) {
            $upcCode = substr($barcode, 1);
            $product = Product::where('kode_produk', $upcCode)->first();
            if ($product) {
                return $product;
            }
        }

        // 3. Fallback sebaliknya: jika input 12 digit (UPC-A), coba cari yang disimpan dengan 13 digit awalan 0
        if (strlen($barcode) === 12) {
            $eanCode = '0'.$barcode;
            $product = Product::where('kode_produk', $eanCode)->first();
            if ($product) {
                return $product;
            }
        }

        return null;
    }
}
