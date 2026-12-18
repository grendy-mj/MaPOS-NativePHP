<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\StoreProfile;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use RuntimeException;

class EscPosReceiptService
{
    public const ESC_INIT = "\x1B@";

    public const ALIGN_LEFT = "\x1Ba\x00";

    public const ALIGN_CENTER = "\x1Ba\x01";

    public const BOLD_ON = "\x1BE\x01";

    public const BOLD_OFF = "\x1BE\x00";

    public const CUT_PARTIAL = "\x1DV\x42\x00";

    /**
     * Bangun payload byte mentah ESC/POS untuk struk penjualan kasir.
     */
    public function buildSaleReceipt(Sale $sale, StoreProfile $profile, ?string $paperWidth = null): string
    {
        $sale->loadMissing(['items', 'kasir', 'cashShift', 'customer']);

        $cols = $this->columnsForWidth($paperWidth ?: $profile->ukuran_kertas);
        $line = str_repeat('-', $cols)."\n";

        $buf = self::ESC_INIT;
        $buf .= $this->buildStoreHeader($profile, $cols, $line);

        $waktu = $sale->waktu ? $sale->waktu->format('d/m/Y H:i:s') : now()->format('d/m/Y H:i:s');
        $buf .= self::ALIGN_LEFT;
        $buf .= $this->formatPair('No. Transaksi', (string) $sale->no_transaksi, $cols);
        $buf .= $this->formatPair('Waktu', $waktu, $cols);
        $buf .= $this->formatPair('Kasir', $sale->nama_kasir_struk, $cols);

        if ($sale->customer) {
            $buf .= $this->formatPair('Member', (string) $sale->customer->nama, $cols);
        }

        $buf .= $line;

        foreach ($sale->items as $item) {
            $buf .= $this->wrapText((string) $item->nama_produk, $cols);

            $qty = (int) $item->qty;
            $unitPrice = $this->formatNumber((float) $item->harga_satuan);
            $subtotal = $this->formatRupiah((float) $item->subtotal);
            $buf .= $this->formatPair("  {$qty} x {$unitPrice}", $subtotal, $cols);

            $hemat = ($qty * (float) $item->harga_satuan) - (float) $item->subtotal;
            if ($hemat > 0.01) {
                $buf .= $this->formatPair('  * Diskon item', '-Rp '.$this->formatNumber($hemat), $cols);
            }
        }

        $buf .= $line;

        $totalJenis = $sale->items->count();
        $totalQty = (int) $sale->items->sum('qty');
        $buf .= $this->formatPair('Total Barang', "{$totalJenis} jenis ({$totalQty} pcs)", $cols);

        if ((float) $sale->potongan_poin > 0) {
            $buf .= $this->formatPair(
                "Tukar Poin ({$sale->poin_dipakai} poin)",
                '-Rp '.$this->formatNumber((float) $sale->potongan_poin),
                $cols
            );
        }

        $buf .= self::BOLD_ON;
        $buf .= $this->formatPair('TOTAL', $this->formatRupiah((float) $sale->total), $cols);
        $buf .= self::BOLD_OFF;

        $metode = strtoupper((string) ($sale->metode_pembayaran ?: 'CASH'));
        $buf .= $this->formatPair("Bayar ({$metode})", $this->formatRupiah((float) $sale->bayar), $cols);

        if ($sale->status_pembayaran === 'piutang') {
            $buf .= self::BOLD_ON;
            $buf .= $this->formatPair('Sisa Bon', $this->formatRupiah((float) $sale->sisa_piutang), $cols);
            $buf .= self::BOLD_OFF;
        } else {
            $buf .= self::BOLD_ON;
            $buf .= $this->formatPair('Kembali', $this->formatRupiah((float) $sale->kembali), $cols);
            $buf .= self::BOLD_OFF;
        }

        if ((int) $sale->poin_didapat > 0) {
            $buf .= $this->formatPair('Poin Didapat', '+'.$sale->poin_didapat.' poin', $cols);
        }

        $buf .= $line;
        $buf .= self::ALIGN_CENTER;
        $buf .= $this->wrapText('*** TERIMA KASIH ATAS KUNJUNGAN ANDA ***', $cols);

        $footer = filled($profile->footer_struk)
            ? (string) $profile->footer_struk
            : 'Barang yang sudah dibeli tidak dapat ditukar/dikembalikan';
        $buf .= $this->wrapText($footer, $cols);
        $buf .= "\n\n\n\n";
        $buf .= self::CUT_PARTIAL;

        return $buf;
    }

    /**
     * Bangun struk uji singkat untuk memastikan printer thermal USB merespons.
     */
    public function buildTestReceipt(StoreProfile $profile, ?string $paperWidth = null): string
    {
        $width = $paperWidth ?: $profile->ukuran_kertas;
        $cols = $this->columnsForWidth($width);
        $line = str_repeat('-', $cols)."\n";

        $buf = self::ESC_INIT;
        $buf .= $this->buildStoreHeader($profile, $cols, $line);
        $buf .= self::ALIGN_CENTER;
        $buf .= self::BOLD_ON;
        $buf .= $this->wrapText('TES CETAK STRUK ESC/POS', $cols);
        $buf .= self::BOLD_OFF;
        $buf .= self::ALIGN_LEFT;
        $buf .= $this->formatPair('Lebar Kertas', $width === '58mm' ? '58mm' : '80mm', $cols);
        $buf .= $this->formatPair('Printer', (string) ($profile->escpos_printer_name ?: '-'), $cols);
        $buf .= $this->formatPair('Waktu Tes', now()->format('d/m/Y H:i:s'), $cols);
        $buf .= $line;
        $buf .= self::ALIGN_CENTER;
        $buf .= $this->wrapText('Printer USB siap digunakan.', $cols);
        $buf .= "\n\n\n\n";
        $buf .= self::CUT_PARTIAL;

        return $buf;
    }

    /**
     * Kirim byte ESC/POS mentah ke printer USB Windows yang telah di-share.
     */
    public function sendRaw(string $bytes, string $printerName): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            throw new RuntimeException('Cetak langsung ESC/POS via Windows Printer Share hanya didukung di sistem operasi Windows.');
        }

        $target = $this->normalizeShareTarget($printerName);
        $tmpFile = tempnam(sys_get_temp_dir(), 'mapos_escpos_');

        if ($tmpFile === false || file_put_contents($tmpFile, $bytes) === false) {
            throw new RuntimeException('Gagal membuat berkas sementara untuk pengiriman ke printer.');
        }

        try {
            $result = Process::timeout(5)->run(['cmd', '/c', 'copy', '/b', $tmpFile, $target]);

            if (! $result->successful()) {
                $detail = trim($result->errorOutput() ?: $result->output());
                throw new RuntimeException(
                    $detail !== ''
                        ? "Gagal mengirim struk ke [{$target}]: {$detail}"
                        : "Gagal mengirim struk ke [{$target}]. Pastikan printer menyala dan sudah di-share di Windows."
                );
            }
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * Normalisasi dan validasi nama share printer Windows (`POS58` -> `\\127.0.0.1\POS58`).
     */
    public function normalizeShareTarget(string $printerName): string
    {
        $trimmed = trim($printerName);
        if ($trimmed === '' || str_contains($trimmed, '..')) {
            throw new InvalidArgumentException('Nama share printer ESC/POS tidak valid.');
        }

        if (preg_match('/^[A-Za-z0-9._ -]{1,80}$/', $trimmed) === 1) {
            return '\\\\127.0.0.1\\'.$trimmed;
        }

        if (str_starts_with($trimmed, '\\\\')) {
            $parts = explode('\\', substr($trimmed, 2));
            if (count($parts) === 2
                && preg_match('/^[A-Za-z0-9._-]+$/', $parts[0]) === 1
                && preg_match('/^[A-Za-z0-9._ -]{1,80}$/', $parts[1]) === 1) {
                return $trimmed;
            }
        }

        throw new InvalidArgumentException('Format nama share printer tidak valid. Contoh: POS58 atau \\\\127.0.0.1\\POS58');
    }

    private function columnsForWidth(?string $paperWidth): int
    {
        return $paperWidth === '58mm' ? 32 : 42;
    }

    private function buildStoreHeader(StoreProfile $profile, int $cols, string $line): string
    {
        $buf = self::ALIGN_CENTER;
        $buf .= self::BOLD_ON;
        $buf .= $this->wrapText((string) ($profile->nama_toko ?: 'MAPOS'), $cols);
        $buf .= self::BOLD_OFF;

        if (filled($profile->slogan)) {
            $buf .= $this->wrapText((string) $profile->slogan, $cols);
        }
        if (filled($profile->alamat)) {
            $buf .= $this->wrapText((string) $profile->alamat, $cols);
        }
        if (filled($profile->telepon)) {
            $buf .= $this->wrapText('Telp: '.$profile->telepon, $cols);
        }

        $buf .= $line;

        return $buf;
    }

    private function formatPair(string $left, string $right, int $cols): string
    {
        $cleanLeft = $this->cleanText($left);
        $cleanRight = $this->cleanText($right);

        $minGap = 1;
        $maxLeft = max(1, $cols - strlen($cleanRight) - $minGap);

        if (strlen($cleanLeft) > $maxLeft) {
            $cleanLeft = substr($cleanLeft, 0, $maxLeft);
        }

        $spaces = max($minGap, $cols - strlen($cleanLeft) - strlen($cleanRight));

        return $cleanLeft.str_repeat(' ', $spaces).$cleanRight."\n";
    }

    private function wrapText(string $text, int $cols): string
    {
        $clean = $this->cleanText($text);
        if ($clean === '') {
            return '';
        }

        return wordwrap($clean, $cols, "\n", true)."\n";
    }

    private function cleanText(string $text): string
    {
        $normalized = str_replace(
            ["\r\n", "\r", "\n", "\t", '–', '—', '•'],
            [' ', ' ', ' ', ' ', '-', '-', '*'],
            $text
        );
        $ascii = preg_replace('/[^\x20-\x7E]/', '', $normalized) ?? '';

        return trim((string) preg_replace('/\s{2,}/', ' ', $ascii));
    }

    private function formatNumber(float $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }

    private function formatRupiah(float $amount): string
    {
        return 'Rp '.$this->formatNumber($amount);
    }
}
