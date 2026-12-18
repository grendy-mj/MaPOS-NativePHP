<?php

use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StoreProfile;
use App\Models\User;
use App\Services\EscPosReceiptService;
use Tests\TestCase;

uses(TestCase::class);

test('escpos service builds 58mm and 80mm sale receipt bytes within column bounds', function () {
    $service = new EscPosReceiptService;

    $profile = new StoreProfile([
        'nama_toko' => 'TOKO MAJU JAYA',
        'slogan' => 'Hemat Setiap Hari',
        'alamat' => 'Jl. Merdeka No. 1',
        'telepon' => '08123456789',
        'footer_struk' => 'Terima kasih sudah berbelanja',
        'ukuran_kertas' => '58mm',
        'escpos_printer_name' => 'POS58',
    ]);

    $kasir = new User(['name' => 'Budi Kasir']);
    $customer = new Customer(['nama' => 'Siti Member']);

    $sale = new Sale([
        'no_transaksi' => 'TRX-20261207-0001',
        'waktu' => now(),
        'total' => 27000,
        'bayar' => 30000,
        'kembali' => 3000,
        'metode_pembayaran' => 'cash',
        'status_pembayaran' => 'lunas',
        'poin_dipakai' => 10,
        'potongan_poin' => 1000,
        'poin_didapat' => 2,
    ]);
    $sale->setRelation('kasir', $kasir);
    $sale->setRelation('cashShift', null);
    $sale->setRelation('customer', $customer);
    $sale->setRelation('items', collect([
        new SaleItem([
            'nama_produk' => 'Indomie Goreng Spesial Extra Pedas Jumbo',
            'qty' => 2,
            'harga_satuan' => 15000,
            'subtotal' => 28000,
        ]),
    ]));

    foreach (['58mm' => 32, '80mm' => 42] as $width => $maxCols) {
        $bytes = $service->buildSaleReceipt($sale, $profile, $width);

        expect($bytes)->toStartWith(EscPosReceiptService::ESC_INIT);
        expect($bytes)->toEndWith(EscPosReceiptService::CUT_PARTIAL);
        expect($bytes)->toContain('TOKO MAJU JAYA');
        expect($bytes)->toContain('TRX-20261207-0001');
        expect($bytes)->toContain('* Diskon item');
        expect($bytes)->toContain('Tukar Poin (10 poin)');
        expect($bytes)->toContain('Rp 27.000');
        expect($bytes)->toContain('+2 poin');

        $printable = str_replace([
            EscPosReceiptService::ESC_INIT,
            EscPosReceiptService::ALIGN_LEFT,
            EscPosReceiptService::ALIGN_CENTER,
            EscPosReceiptService::BOLD_ON,
            EscPosReceiptService::BOLD_OFF,
            EscPosReceiptService::CUT_PARTIAL,
        ], '', $bytes);

        foreach (explode("\n", $printable) as $line) {
            expect(strlen($line))->toBeLessThanOrEqual($maxCols);
        }
    }
});

test('escpos service normalizes valid printer share names and rejects unsafe input', function () {
    $service = app(EscPosReceiptService::class);

    expect($service->normalizeShareTarget('POS58'))->toBe('\\\\127.0.0.1\\POS58');
    expect($service->normalizeShareTarget('\\\\192.168.1.25\\EPSON TM'))->toBe('\\\\192.168.1.25\\EPSON TM');

    expect(fn () => $service->normalizeShareTarget(''))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->normalizeShareTarget('POS58 & calc'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->normalizeShareTarget('..\\..\\secret'))->toThrow(InvalidArgumentException::class);
});
