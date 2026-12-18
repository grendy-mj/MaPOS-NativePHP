<?php

use App\Enums\UserRole;
use App\Livewire\Admin\BarcodeGenerator;
use App\Models\Golongan;
use App\Models\Product;
use App\Models\User;
use App\Services\BarcodeService;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed();
});

test('admin can access barcode generator page', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    $this->actingAs($admin)
        ->get(route('admin.barcode.index'))
        ->assertOk()
        ->assertSee('Generator & Validasi Barcode');
});

test('generate next internal code avoids existing, soft deleted, and skipped codes', function () {
    $golongan = Golongan::create([
        'kode_golongan' => '77',
        'nama_golongan' => 'Golongan Uji 77',
    ]);
    $service = new BarcodeService;

    $firstExpected = $service->generateInternalCode('77', 1);
    $secondExpected = $service->generateInternalCode('77', 2);
    $thirdExpected = $service->generateInternalCode('77', 3);

    $deletedProduct = Product::first()->replicate();
    $deletedProduct->golongan_id = $golongan->id;
    $deletedProduct->kode_produk = $secondExpected;
    $deletedProduct->nama = 'Produk Deleted Uji';
    $deletedProduct->save();
    $deletedProduct->delete();

    // count(withTrashed) = 1 -> starts from seq 2 ($secondExpected exists trashed),
    // skips $thirdExpected via $skipCode -> returns seq 4
    $fourthExpected = $service->generateInternalCode('77', 4);
    expect($service->generateNextInternalCode($golongan->id, '77', $thirdExpected))
        ->toBe($fourthExpected);

    // Without $skipCode collision on $thirdExpected, skips trashed $secondExpected and returns $thirdExpected
    expect($service->generateNextInternalCode($golongan->id, '77', $firstExpected))
        ->toBe($thirdExpected);
});

test('typing new barcode clears stale selected product id and repeated generateInternal produces distinct codes', function () {
    $admin = User::where('role', UserRole::Admin)->first();
    $product = Product::first();
    $golongan = Golongan::first();

    $component = Livewire::actingAs($admin)
        ->test(BarcodeGenerator::class)
        ->set('selectedProductId', $product->id)
        ->assertSet('barcode', $product->kode_produk)
        ->set('barcode', 'PROD-CUSTOM-NEW')
        ->assertSet('selectedProductId', '')
        ->call('generateInternal', $golongan->id);

    $firstCode = $component->get('barcode');
    expect($firstCode)->not->toBeEmpty();

    $component->call('generateInternal', $golongan->id);
    $secondCode = $component->get('barcode');

    expect($secondCode)->not->toBeEmpty();
    expect($secondCode)->not->toBe($firstCode);
});

test('scanner status reflects empty, invalid check digit, and valid barcodes accurately', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    Livewire::actingAs($admin)
        ->test(BarcodeGenerator::class)
        ->set('barcode', '')
        ->assertSee('Belum Siap')
        ->set('barcode', '8998866200230')
        ->assertSee('Perlu Perbaikan')
        ->set('barcode', '8998866200233')
        ->assertSee('Siap Dipindai');
});
