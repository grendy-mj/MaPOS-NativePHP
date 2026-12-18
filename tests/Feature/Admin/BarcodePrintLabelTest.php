<?php

use App\Enums\UserRole;
use App\Livewire\Admin\BarcodePrintLabel;
use App\Models\Golongan;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed();
});

test('admin can access barcode print label page', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    $this->actingAs($admin)
        ->get(route('admin.barcode.print-label'))
        ->assertOk()
        ->assertSee('Cetak Label Barcode Produk');
});

test('kasir cannot access barcode print label page', function () {
    $kasir = User::where('role', UserRole::Kasir)->first();

    $this->actingAs($kasir)
        ->get(route('admin.barcode.print-label'))
        ->assertForbidden();
});

test('admin can add product to queue and customize copies', function () {
    $admin = User::where('role', UserRole::Admin)->first();
    $product = Product::first();

    Livewire::actingAs($admin)
        ->test(BarcodePrintLabel::class)
        ->call('addToQueue', $product->id)
        ->assertSee($product->nama)
        ->call('updateCopies', $product->id, 12);
});

test('admin can clear print queue', function () {
    $admin = User::where('role', UserRole::Admin)->first();
    $product = Product::first();

    Livewire::actingAs($admin)
        ->test(BarcodePrintLabel::class)
        ->call('addToQueue', $product->id)
        ->assertSee($product->nama)
        ->call('clearQueue')
        ->assertSet('printQueue', []);
});

test('golongan filter is preserved when search matches kode_produk from another golongan', function () {
    $admin = User::where('role', UserRole::Admin)->first();
    $golongans = Golongan::take(2)->get();
    expect($golongans)->toHaveCount(2);

    $template = Product::first();

    $otherProduct = $template->replicate();
    $otherProduct->golongan_id = $golongans[1]->id;
    $otherProduct->kode_produk = '9998887776661';
    $otherProduct->nama = 'Produk Golongan Lain Unik';
    $otherProduct->save();

    $matchingProduct = $template->replicate();
    $matchingProduct->golongan_id = $golongans[0]->id;
    $matchingProduct->kode_produk = '9998887776662';
    $matchingProduct->nama = 'Produk Golongan Pertama';
    $matchingProduct->save();

    Livewire::actingAs($admin)
        ->test(BarcodePrintLabel::class)
        ->set('selectedGolongan', $golongans[0]->id)
        ->set('search', '999888777666')
        ->assertSee($matchingProduct->nama)
        ->assertDontSee($otherProduct->nama)
        ->call('addAllFiltered')
        ->assertSet("printQueue.{$matchingProduct->id}.kode_produk", '9998887776662')
        ->assertSet("printQueue.{$otherProduct->id}", null);
});

test('print queue copies clamp between 1 and 100 via live model updates', function () {
    $admin = User::where('role', UserRole::Admin)->first();
    $product = Product::first();

    Livewire::actingAs($admin)
        ->test(BarcodePrintLabel::class)
        ->call('addToQueue', $product->id)
        ->set("printQueue.{$product->id}.copies", 0)
        ->assertSet("printQueue.{$product->id}.copies", 1)
        ->set("printQueue.{$product->id}.copies", 250)
        ->assertSet("printQueue.{$product->id}.copies", 100);
});

test('custom query code mounts cleanly without rp 0 and print area sits outside no-print', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    $response = $this->actingAs($admin)
        ->get(route('admin.barcode.print-label', ['code' => 'CUSTOM-CODE-999']));

    $response->assertOk()
        ->assertSee('Barcode: CUSTOM-CODE-999')
        ->assertSee('CUSTOM-CODE-999')
        ->assertDontSee('Rp 0');

    $html = $response->getContent();
    $noPrintPos = strpos($html, 'class="no-print');
    $printAreaPos = strpos($html, 'class="hidden print-area"');

    expect($noPrintPos)->not->toBeFalse();
    expect($printAreaPos)->not->toBeFalse();
    expect($printAreaPos)->toBeGreaterThan($noPrintPos);

    // $between starts after .no-print's "<div" and ends after .print-area's "<div",
    // so balanced markup inside .no-print has equal <div and </div> counts.
    $between = substr($html, $noPrintPos, $printAreaPos - $noPrintPos);
    $openedDivs = substr_count($between, '<div');
    $closedDivs = substr_count($between, '</div>');
    expect($openedDivs)->toBe($closedDivs);
});
