<?php

use App\Enums\UserRole;
use App\Livewire\Admin\BarcodePrintLabel;
use App\Livewire\Admin\PembelianIndex;
use App\Livewire\Admin\PengeluaranIndex;
use App\Livewire\Admin\PenggajianIndex;
use App\Livewire\Kasir\PosIndex;
use App\Livewire\Settings\Profile;
use App\Models\Golongan;
use App\Models\Pengeluaran;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

test('updating profile email does not lock user out of dashboard routes', function () {
    $user = User::factory()->create([
        'email' => 'kasir-lama@mapos.test',
        'role' => UserRole::Admin,
        'email_verified_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('name', $user->name)
        ->set('email', 'kasir-baru@mapos.test')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $freshUser = $user->fresh();
    expect($freshUser?->email)->toBe('kasir-lama@mapos.test');
    expect($freshUser?->email_verified_at)->not->toBeNull();

    $this->actingAs($freshUser)->get('/dashboard')->assertRedirect(route('admin.dashboard'));
    $this->actingAs($freshUser)->get(route('admin.dashboard'))->assertOk();
    $this->actingAs($freshUser)->get(route('appearance.edit'))->assertOk();
});

test('clearing pos cart qty input removes item cleanly without type error', function () {
    $kasir = User::factory()->create(['role' => UserRole::Kasir]);
    $golongan = Golongan::create(['kode_golongan' => '01', 'nama_golongan' => 'Umum']);
    $product = Product::create([
        'kode_produk' => 'PRD-QTY-01',
        'nama' => 'Buku Tulis',
        'golongan_id' => $golongan->id,
        'satuan' => 'pcs',
        'harga_beli' => 2000,
        'harga_retail' => 4000,
        'stok_etalase' => 10,
        'stok_gudang' => 0,
        'stok' => 10,
        'min_stok' => 1,
    ]);

    Livewire::actingAs($kasir)
        ->test(PosIndex::class)
        ->call('addProductToCart', $product->id)
        ->assertCount('cart', 1)
        ->call('updateQty', $product->id, '')
        ->assertCount('cart', 0)
        ->assertHasNoErrors();
});

test('clearing or malforming month filter does not crash admin pages', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    Livewire::actingAs($admin)
        ->test(PembelianIndex::class)
        ->set('filterBulan', '')
        ->assertOk()
        ->set('filterBulan', 'invalid')
        ->assertOk();

    Livewire::actingAs($admin)
        ->test(PengeluaranIndex::class)
        ->set('filterBulan', '')
        ->assertOk()
        ->set('filterBulan', 'invalid')
        ->assertOk();

    Livewire::actingAs($admin)
        ->test(PenggajianIndex::class)
        ->set('filterBulan', '')
        ->assertOk()
        ->set('filterBulan', 'invalid')
        ->assertOk();
});

test('produk index ignores invalid url sort parameters and renders safely with soft-deleted golongan', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $golongan = Golongan::create(['kode_golongan' => '09', 'nama_golongan' => 'Arsip']);
    Product::create([
        'kode_produk' => 'PRD-SOFT-01',
        'nama' => 'Produk Tanpa Golongan',
        'golongan_id' => $golongan->id,
        'satuan' => 'pcs',
        'harga_beli' => 1000,
        'harga_retail' => 2000,
        'stok_etalase' => 1,
        'stok_gudang' => 0,
        'stok' => 1,
        'min_stok' => 5,
    ]);
    $golongan->delete();

    $this->actingAs($admin)
        ->get('/admin/produk?sort=nonexistent_column&dir=invalid_dir')
        ->assertOk()
        ->assertSee('Produk Tanpa Golongan');
});

test('pengeluaran reference numbers do not collide after soft delete', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $component = Livewire::actingAs($admin)
        ->test(PengeluaranIndex::class)
        ->set('kategori', 'operasional')
        ->set('nominal', 15000)
        ->set('keterangan', 'Biaya pertama')
        ->call('save')
        ->assertHasNoErrors();

    $first = Pengeluaran::firstOrFail();
    $component->call('delete', $first->id);

    $component
        ->set('kategori', 'operasional')
        ->set('nominal', 20000)
        ->set('keterangan', 'Biaya kedua')
        ->call('save')
        ->assertHasNoErrors();

    expect(Pengeluaran::withTrashed()->count())->toBe(2);
});

test('mapos svg logo icon is removed from login and sidebar views', function () {
    $this->get('/login')
        ->assertOk()
        ->assertDontSee('POS Retail Terminal');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee('POS Retail Terminal');
});

test('barcode print queue omits raw svg from livewire state while rendering svg preview', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $golongan = Golongan::create(['kode_golongan' => '02', 'nama_golongan' => 'Label']);
    $product = Product::create([
        'kode_produk' => '2000200000015',
        'nama' => 'Produk Label',
        'golongan_id' => $golongan->id,
        'satuan' => 'pcs',
        'harga_beli' => 1000,
        'harga_retail' => 2500,
        'stok_etalase' => 10,
        'stok_gudang' => 0,
        'stok' => 10,
        'min_stok' => 1,
    ]);

    $component = Livewire::actingAs($admin)
        ->test(BarcodePrintLabel::class)
        ->call('addToQueue', $product->id);

    $queue = $component->get('printQueue');
    expect($queue)->toHaveKey($product->id);
    expect($queue[$product->id])->not->toHaveKey('svg');
    $component->assertSeeHtml('<svg');
});
