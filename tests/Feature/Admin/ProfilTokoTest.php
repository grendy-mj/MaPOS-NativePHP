<?php

use App\Enums\UserRole;
use App\Livewire\Admin\BarcodePrintLabel;
use App\Livewire\Admin\LaporanPenjualan;
use App\Livewire\Admin\ProfilToko;
use App\Livewire\Kasir\RiwayatPenjualan;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Jabatan;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StoreProfile;
use App\Models\Supplier;
use App\Models\User;
use App\Services\QrisService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed();
});

test('store profile singleton defaults to valid initial values', function () {
    $profile = StoreProfile::getProfile();

    expect($profile)->not->toBeNull();
    expect($profile->nama_toko)->toBe('MAPOS MINIMARKET');
    expect($profile->app_name)->toBe('MaPOS');
    expect($profile->ukuran_kertas)->toBe('58mm');
    expect($profile->kasir_max_refund)->toBe(50000);
});

test('admin can access profil toko page', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    $this->actingAs($admin)
        ->get(route('admin.profil-toko'))
        ->assertOk()
        ->assertSee('Profil Toko')
        ->assertSee('Pratinjau Struk Kasir');
});

test('kasir cannot access profil toko page', function () {
    $kasir = User::where('role', UserRole::Kasir)->first();

    $this->actingAs($kasir)
        ->get(route('admin.profil-toko'))
        ->assertForbidden();
});

test('admin can update profil toko and receipt format', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->set('nama_toko', 'TOKO BERKAH JAYA')
        ->set('slogan', 'Belanja Murah & Lengkap')
        ->set('alamat', 'Jl. Malioboro No. 45, Yogyakarta')
        ->set('telepon', '0812-9988-7766')
        ->set('email', 'kontak@berkahjaya.com')
        ->set('footer_struk', 'Terima kasih atas kunjungan Anda di Berkah Jaya!')
        ->set('ukuran_kertas', '80mm')
        ->set('escpos_printer_name', 'POS80')
        ->set('kasir_max_refund', 100000)
        ->call('save')
        ->assertHasNoErrors();

    $profile = StoreProfile::getProfile();
    expect($profile->nama_toko)->toBe('TOKO BERKAH JAYA');
    expect($profile->slogan)->toBe('Belanja Murah & Lengkap');
    expect($profile->alamat)->toBe('Jl. Malioboro No. 45, Yogyakarta');
    expect($profile->telepon)->toBe('0812-9988-7766');
    expect($profile->email)->toBe('kontak@berkahjaya.com');
    expect($profile->footer_struk)->toBe('Terima kasih atas kunjungan Anda di Berkah Jaya!');
    expect($profile->ukuran_kertas)->toBe('80mm');
    expect($profile->escpos_printer_name)->toBe('POS80');
    expect($profile->kasir_max_refund)->toBe(100000);
});

test('profil toko validates required nama_toko and valid ukuran_kertas', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->set('nama_toko', '')
        ->set('ukuran_kertas', 'invalid-size')
        ->set('escpos_printer_name', 'POS58 & del')
        ->set('kasir_max_refund', -1)
        ->call('save')
        ->assertHasErrors(['nama_toko', 'ukuran_kertas', 'escpos_printer_name', 'kasir_max_refund']);
});

test('store profile nama_toko and ukuran_kertas propagate to print views', function () {
    $admin = User::where('role', UserRole::Admin)->first();
    $kasir = User::where('role', UserRole::Kasir)->first();

    StoreProfile::getProfile()->update([
        'nama_toko' => 'TOKO SINAR HARAPAN',
        'ukuran_kertas' => '58mm',
    ]);

    Livewire::actingAs($admin)
        ->test(BarcodePrintLabel::class)
        ->assertSet('storeName', 'TOKO SINAR HARAPAN');

    $sale = Sale::create([
        'no_transaksi' => 'TRX-PAPER-01',
        'kasir_id' => $kasir->id,
        'waktu' => now(),
        'total' => 10000,
        'bayar' => 10000,
        'kembali' => 0,
    ]);

    Livewire::actingAs($admin)
        ->test(LaporanPenjualan::class)
        ->call('showReceipt', $sale->id)
        ->assertSeeHtml('<option value="58mm" selected>Thermal 58mm</option>');

    Livewire::actingAs($kasir)
        ->test(RiwayatPenjualan::class)
        ->call('showReceipt', $sale->id)
        ->assertSeeHtml('<option value="58mm" selected>Thermal 58mm</option>');
});

test('database seeder seeds master operasional tables idempotently', function () {
    // Seed twice to verify idempotency
    $this->seed();

    expect(Jabatan::count())->toBeGreaterThanOrEqual(3);
    expect(Employee::count())->toBeGreaterThanOrEqual(2);
    expect(Customer::count())->toBeGreaterThanOrEqual(2);
    expect(Supplier::count())->toBeGreaterThanOrEqual(2);
    expect(Product::count())->toBeGreaterThanOrEqual(15);
    expect(StoreProfile::count())->toBe(1);
});

test('admin can upload and remove custom store logo via profil toko', function () {
    Storage::fake('local');

    $admin = User::where('role', UserRole::Admin)->first();
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $file = UploadedFile::fake()->createWithContent('logo.png', $pngBytes);

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->set('logo', $file)
        ->call('save')
        ->assertHasNoErrors();

    $profile = StoreProfile::getProfile()->fresh();
    expect($profile->logo_path)->toStartWith('store-logos/');
    Storage::disk('local')->assertExists($profile->logo_path);

    $this->get(route('store-logo'))->assertOk();

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->call('removeLogo')
        ->assertHasNoErrors();

    expect(StoreProfile::getProfile()->fresh()->logo_path)->toBeNull();
    Storage::disk('local')->assertMissing($profile->logo_path);
    $this->get(route('store-logo'))->assertNotFound();
});

test('admin can save manual qris static payload and generate rp100 test qr', function () {
    $qris = new QrisService;
    $body = '00020101021153033605802ID5910MAPOS MART6007BANDUNG';
    $payload = $body.'6304'.$qris->calculateCrc16($body.'6304');

    $admin = User::where('role', UserRole::Admin)->first();

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->set('qris_enabled', true)
        ->set('qris_mode', 'manual_dynamic')
        ->set('qris_static_payload', $payload)
        ->call('save')
        ->assertHasNoErrors()
        ->call('openQrisTestModal')
        ->assertSet('showQrisTestModal', true);

    $profile = StoreProfile::getProfile()->fresh();
    expect($profile->qris_enabled)->toBeTrue();
    expect($profile->qris_merchant_name)->toBe('MAPOS MART');
    expect($profile->qris_merchant_city)->toBe('BANDUNG');
});

test('admin can rename and clear app_name independently from nama_toko', function () {
    $admin = User::where('role', UserRole::Admin)->first();

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->set('app_name', 'KasirKu POS')
        ->call('save')
        ->assertHasNoErrors();

    $profile = StoreProfile::getProfile()->fresh();
    expect($profile->app_name)->toBe('KasirKu POS');
    expect($profile->nama_toko)->toBe('MAPOS MINIMARKET');

    $this->actingAs($admin)
        ->get(route('admin.profil-toko'))
        ->assertOk()
        ->assertSee('<title>Profil Toko - KasirKu POS</title>', false)
        ->assertSee('KasirKu POS v1.1.4');

    $this->app['auth']->logout();
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('KasirKu POS');

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->call('clearAppName')
        ->assertHasNoErrors()
        ->assertSet('app_name', '');

    expect(StoreProfile::getProfile()->fresh()->app_name)->toBeNull();

    $this->actingAs($admin)
        ->get(route('admin.profil-toko'))
        ->assertOk()
        ->assertSee('<title>Profil Toko</title>', false)
        ->assertDontSee('KasirKu POS v1.1.4')
        ->assertDontSee('MaPOS v1.1.4')
        ->assertSee('v1.1.4');

    Livewire::actingAs($admin)
        ->test(ProfilToko::class)
        ->set('app_name', '   ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('app_name', '');

    expect(StoreProfile::getProfile()->fresh()->app_name)->toBeNull();

    $this->actingAs($admin)
        ->get(route('admin.profil-toko'))
        ->assertOk()
        ->assertSee('aria-label="'.config('app.name', 'MaPOS').'"', false);
});
