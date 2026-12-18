<div
    x-data="{
        showGuide: false,
        focusScanner() {
            this.$nextTick(() => {
                const modal = document.querySelector('flux-modal[open], [data-flux-modal][open]');
                if (modal) return;
                const el = document.getElementById('barcode-input-field');
                if (el) el.focus();
            });
        }
    }"
    x-init="
        focusScanner();
        if (typeof Livewire !== 'undefined' && !window.__maposPosMorphHook) {
            window.__maposPosMorphHook = true;
            Livewire.hook('morph.updated', () => {
                requestAnimationFrame(() => {
                    const modal = document.querySelector('flux-modal[open], [data-flux-modal][open]');
                    if (modal) return;
                    const el = document.getElementById('barcode-input-field');
                    if (el && document.activeElement !== el && !document.activeElement?.matches('input, select, textarea')) {
                        el.focus();
                    }
                });
            });
        }
    "
    @keydown.window.f2.prevent="if(!showGuide && !document.querySelector('flux-modal[open], [data-flux-modal][open]')) { $wire.openSearchModal(); }"
    @keydown.window.f8.prevent="if(!showGuide && !document.querySelector('flux-modal[open], [data-flux-modal][open]') && {{ count($cart) }} > 0 && {{ $activeShift ? 'true' : 'false' }}) { $wire.openPayment(); }"
    @keydown.window.f9.prevent="if(!showGuide && !document.querySelector('flux-modal[open], [data-flux-modal][open]') && {{ count($cart) }} > 0 && confirm('Kosongkan seluruh item di keranjang?')) { $wire.clearCart(); }"
    @keydown.window.f10.prevent="if(!showGuide && !document.querySelector('flux-modal[open], [data-flux-modal][open]') && {{ $activeShift ? 'true' : 'false' }}) { $wire.confirmCloseShift(); }"
    class="space-y-4">
    <!-- CSS Cetak Struk Khusus (@media print fallback) -->
    <style>
        @media print {
            body * {
                visibility: hidden !important;
            }

            dialog,
            [data-flux-modal],
            flux-modal,
            [popover] {
                position: static !important;
                inset: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                background: transparent !important;
                box-shadow: none !important;
                overflow: visible !important;
                max-height: none !important;
                max-width: none !important;
                width: auto !important;
            }

            #receipt-print-area,
            #receipt-print-area *,
            #shift-receipt-print-area,
            #shift-receipt-print-area * {
                visibility: visible !important;
            }

            #receipt-print-area,
            #shift-receipt-print-area {
                position: fixed !important;
                left: 0 !important;
                top: 0 !important;
                width: 72mm !important;
                max-width: 72mm !important;
                margin: 0 !important;
                padding: 4mm 2mm !important;
                border: none !important;
                box-shadow: none !important;
                background: white !important;
                color: black !important;
                font-family: 'Courier New', Courier, monospace !important;
                font-size: 11px !important;
            }

            @page {
                size: 80mm auto;
                margin: 0;
            }
        }
    </style>

    <!-- Header Kasir: Status Bar Bersih & Profesional -->
    <div class="no-print flex flex-col md:flex-row md:items-center md:justify-between gap-3 pb-4 border-b border-zinc-200 dark:border-zinc-800">
        <div>
            <flux:heading size="xl" level="1">Layar Kasir</flux:heading>
            <flux:subheading class="mt-0.5">
                Kasir: <strong>{{ $activeShift ? $activeShift->nama_petugas_display : auth()->user()->name }}</strong> &bull;
                {{ now()->translatedFormat('l, d F Y') }}
            </flux:subheading>
        </div>

        <!-- Tombol Aksi Cepat Header, Status Shift Laci & Bantuan Scanner -->
        <div class="flex flex-wrap items-center gap-2">
            @if($activeShift)
            <div class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg bg-zinc-100 dark:bg-zinc-800/80 border border-zinc-200 dark:border-zinc-700 text-xs">
                <div class="flex items-center gap-1.5 text-zinc-600 dark:text-zinc-400">
                    <span>Modal: <strong class="font-mono tabular-nums text-zinc-900 dark:text-zinc-100">Rp {{ number_format($saldoAwal, 0, ',', '.') }}</strong></span>
                </div>
                <div class="h-3 w-px bg-zinc-300 dark:bg-zinc-700"></div>
                <div class="text-zinc-600 dark:text-zinc-400">
                    <span>Kas Laci: <strong class="font-mono tabular-nums text-emerald-700 dark:text-emerald-400 font-bold">Rp {{ number_format($saldoKasSaatIni, 0, ',', '.') }}</strong></span>
                </div>
            </div>

            <button
                type="button"
                wire:click="confirmCloseShift"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/50 border border-rose-200 dark:border-rose-800 transition"
                title="Tutup Shift & Rekap Laci Kasir (F10)">
                <flux:icon name="arrow-right-start-on-rectangle" class="size-3.5" />
                <span>Tutup Shift</span>
                <kbd class="px-1 py-0.5 rounded bg-rose-100 dark:bg-rose-900/60 font-mono text-[10px] font-bold">F10</kbd>
            </button>
            @else
            <button
                type="button"
                wire:click="openShiftModal"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold text-white bg-zinc-900 dark:bg-zinc-100 dark:text-zinc-900 hover:bg-zinc-800 dark:hover:bg-zinc-200 transition">
                <flux:icon name="lock-open" class="size-3.5" />
                <span>Buka Shift Kasir</span>
            </button>
            @endif

            <button
                type="button"
                @click="showGuide = true"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-medium text-zinc-700 dark:text-zinc-200 hover:text-zinc-900 dark:hover:text-zinc-100 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 border border-zinc-200 dark:border-zinc-700 transition"
                title="Panduan Hubungkan Scanner HP">
                <flux:icon name="device-phone-mobile" class="size-4 text-emerald-700 dark:text-emerald-400" />
                <span>Scanner HP</span>
            </button>
        </div>
    </div>

    <!-- Layout Workstation POS: 68% Area Kerja (Scanner, Keranjang, Produk Cepat) | 32% Panel Checkout Kasir -->
    <div class="no-print grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

        <!-- AREA KIRI (lg:col-span-8): Barcode Input & Keranjang Belanja Dominan -->
        <div class="lg:col-span-8 space-y-4">

            <!-- Bar Pemindai Barcode (Scanner Bar) -->
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 p-3 shadow-xs">
                <div class="flex items-center justify-between mb-2">
                    <label for="barcode-input-field" class="text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 flex items-center gap-2">
                        <flux:icon name="qr-code" class="size-4 text-emerald-700 dark:text-emerald-400" />
                        <span>Pemindai Barcode</span>
                    </label>
                </div>

                <form wire:submit.prevent="scanBarcode" @submit="focusScanner()" class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <input
                            id="barcode-input-field"
                            wire:model="barcodeInput"
                            type="text"
                            placeholder="Arahkan scanner ke barcode atau ketik kode produk..."
                            class="w-full py-2.5 pl-10 pr-4 text-sm font-mono rounded-lg border border-zinc-300 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-500 dark:placeholder:text-zinc-400 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400 focus:bg-white dark:focus:bg-zinc-900 transition"
                            autocomplete="off"
                            autofocus />
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-zinc-500 dark:text-zinc-400">
                            <flux:icon name="bars-3-bottom-left" class="size-4" />
                        </div>
                    </div>

                    <button
                        type="button"
                        wire:click="openSearchModal"
                        class="px-3.5 py-2.5 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-xs font-medium text-zinc-800 dark:text-zinc-200 transition whitespace-nowrap flex items-center gap-1.5">
                        <flux:icon name="magnifying-glass" class="size-4" />
                        <kbd class="px-1 py-0.5 rounded bg-zinc-200 dark:bg-zinc-700 font-mono text-[10px]">F2</kbd>
                        <span>Cari</span>
                    </button>
                </form>
            </div>

            <!-- Tabel Keranjang Belanja (High-Density) -->
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 overflow-hidden shadow-xs">
                <!-- Baris Judul Keranjang -->
                <div class="px-4 py-2.5 bg-zinc-50 dark:bg-zinc-800/60 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <flux:icon name="shopping-cart" class="size-4 text-zinc-600 dark:text-zinc-400" />
                        <span class="font-bold text-xs uppercase tracking-wider text-zinc-800 dark:text-zinc-200">Keranjang Belanja</span>
                        <span class="text-xs font-mono font-medium text-zinc-600 dark:text-zinc-400">({{ count($cart) }} item)</span>
                    </div>

                    @if(count($cart) > 0)
                    <button
                        type="button"
                        wire:click="clearCart"
                        wire:confirm="Kosongkan seluruh item di keranjang?"
                        class="text-xs font-medium text-rose-600 dark:text-rose-400 hover:underline flex items-center gap-1.5">
                        <flux:icon name="trash" class="size-3.5" />
                        <span>Kosongkan</span>
                        <kbd class="px-1 py-0.5 rounded bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 font-mono text-[10px]">F9</kbd>
                    </button>
                    @endif
                </div>

                <!-- Kontainer Tabel Scrollable -->
                <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="bg-zinc-50 dark:bg-zinc-800/90 text-zinc-600 dark:text-zinc-400 uppercase text-[11px] font-semibold border-b border-zinc-200 dark:border-zinc-800 sticky top-0 z-10">
                            <tr>
                                <th class="py-2 px-3 w-8 text-center">#</th>
                                <th class="py-2 px-3">Produk & Barcode</th>
                                <th class="py-2 px-3 text-right">Harga</th>
                                <th class="py-2 px-3 text-center w-32">Jumlah</th>
                                <th class="py-2 px-3 text-right">Subtotal</th>
                                <th class="py-2 px-3 w-12 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                            @php $no = 1; @endphp
                            @forelse($cart as $id => $item)
                            <tr wire:key="cart-item-{{ $id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800/40 transition">
                                <td class="py-2 px-3 text-center font-mono tabular-nums text-zinc-600 dark:text-zinc-400 font-normal">
                                    {{ $no++ }}
                                </td>
                                <td class="py-2 px-3">
                                    <div class="font-semibold text-zinc-900 dark:text-zinc-100 text-xs">
                                        {{ $item['nama'] }}
                                    </div>
                                    <div class="flex items-center gap-2 text-[11px] font-mono text-zinc-600 dark:text-zinc-400">
                                        <span>{{ $item['kode_produk'] }}</span>
                                        <span>&bull;</span>
                                        <span>{{ $item['satuan'] }}</span>
                                        @if(!empty($item['tier_harga']))
                                        <span class="px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 font-semibold font-sans">{{ $item['tier_harga'] }}</span>
                                        @endif
                                        @if($item['diskon'] > 0)
                                        <span class="text-rose-600 dark:text-rose-400 font-semibold font-sans">Diskon {{ $item['diskon'] }}%</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-2 px-3 text-right font-mono tabular-nums whitespace-nowrap">
                                    @if($item['diskon'] > 0)
                                    <div class="text-[10px] line-through text-zinc-500 dark:text-zinc-400">
                                        Rp {{ number_format($item['harga_satuan'], 0, ',', '.') }}
                                    </div>
                                    <div class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        Rp {{ number_format($item['harga_satuan'] * (1 - $item['diskon'] / 100), 0, ',', '.') }}
                                    </div>
                                    @else
                                    <div class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        Rp {{ number_format($item['harga_satuan'], 0, ',', '.') }}
                                    </div>
                                    @endif
                                </td>
                                <td class="py-2 px-3">
                                    <div class="flex items-center justify-center gap-1">
                                        <button
                                            type="button"
                                            wire:click="decrementQty('{{ $id }}')"
                                            @disabled($item['qty'] <= 1)
                                            aria-label="Kurangi jumlah {{ $item['nama'] }}"
                                            class="size-9 sm:size-8 flex items-center justify-center rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-zinc-800 dark:text-zinc-200 font-bold transition disabled:opacity-40 disabled:cursor-not-allowed">
                                            &minus;
                                        </button>
                                        <input
                                            type="number"
                                            min="1"
                                            max="{{ $item['stok_max'] }}"
                                            value="{{ $item['qty'] }}"
                                            aria-label="Jumlah {{ $item['nama'] }}"
                                            wire:change="updateQty('{{ $id }}', $event.target.value)"
                                            class="w-12 text-center py-1 text-xs font-mono tabular-nums font-bold rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400" />
                                        <button
                                            type="button"
                                            wire:click="incrementQty('{{ $id }}')"
                                            @disabled($item['stok_max'] > 0 && $item['qty'] >= $item['stok_max'])
                                            aria-label="Tambah jumlah {{ $item['nama'] }}"
                                            class="size-9 sm:size-8 flex items-center justify-center rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-zinc-800 dark:text-zinc-200 font-bold transition disabled:opacity-40 disabled:cursor-not-allowed">
                                            +
                                        </button>
                                    </div>
                                </td>
                                <td class="py-2 px-3 text-right font-mono tabular-nums font-bold text-zinc-900 dark:text-zinc-100 whitespace-nowrap">
                                    Rp {{ number_format($item['subtotal'], 0, ',', '.') }}
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <button
                                        type="button"
                                        wire:click="removeItem('{{ $id }}')"
                                        aria-label="Hapus {{ $item['nama'] }}"
                                        class="inline-flex size-8 items-center justify-center rounded-lg text-zinc-500 dark:text-zinc-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition"
                                        title="Hapus baris">
                                        <flux:icon name="trash" class="size-4" />
                                    </button>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6" class="py-12 text-center text-zinc-600 dark:text-zinc-400">
                                    <div class="font-medium text-zinc-700 dark:text-zinc-300 mb-1">Keranjang masih kosong</div>
                                    <div class="text-xs text-zinc-600 dark:text-zinc-400">Scan barcode barang belanjaan atau tekan <kbd class="px-1.5 py-0.5 rounded border border-zinc-300 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 font-mono text-[11px] font-semibold text-zinc-800 dark:text-zinc-200">F2</kbd> untuk cari produk.</div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Produk Cepat / Populer (Compact Grid) -->
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 p-3 shadow-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">Produk Cepat (Klik Tambah)</span>
                    <span class="text-[11px] text-zinc-600 dark:text-zinc-400">8 produk aktif</span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    @forelse($quickProducts as $product)
                    <button
                        type="button"
                        wire:click="selectProduct('{{ $product->id }}')"
                        class="p-2.5 text-left rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/60 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:border-zinc-400 dark:hover:border-zinc-600 transition flex flex-col justify-between">
                        <div class="space-y-0.5">
                            <div class="text-xs font-medium text-zinc-900 dark:text-zinc-100 truncate">
                                {{ $product->nama }}
                            </div>
                            <div class="text-[10px] font-mono text-zinc-600 dark:text-zinc-400">
                                {{ $product->kode_produk }}
                            </div>
                        </div>
                        <div class="pt-1.5 flex items-center justify-between font-mono tabular-nums">
                            <span class="text-xs font-bold text-emerald-700 dark:text-emerald-400">
                                Rp {{ number_format($product->harga_retail, 0, ',', '.') }}
                            </span>
                            <span class="text-[10px] text-zinc-600 dark:text-zinc-400">
                                Stok: {{ $product->stok }}
                            </span>
                        </div>
                    </button>
                    @empty
                    <div class="col-span-2 sm:col-span-4 py-3 text-center text-xs text-zinc-600 dark:text-zinc-400">
                        Belum ada data produk tersedia.
                    </div>
                    @endforelse
                </div>
            </div>

        </div>

        <!-- PANEL KANAN (lg:col-span-4): Total Tagihan & Konsol Kasir (Sticky) -->
        <div class="lg:col-span-4 space-y-3 sticky top-4">

            <!-- Card Member & Poin (Opsional) -->
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 p-3 shadow-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 flex items-center gap-1.5">
                        <flux:icon name="user" class="size-3.5" />
                        <span>Pelanggan / Member</span>
                    </span>
                    @if($selectedCustomer)
                    <button type="button" wire:click="clearCustomer" class="text-[11px] text-rose-600 dark:text-rose-400 hover:underline">Lepas</button>
                    @endif
                </div>

                @if($selectedCustomer)
                <div class="p-2 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 text-xs space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-zinc-900 dark:text-zinc-100">{{ $selectedCustomer->nama }}</span>
                        <span class="font-mono text-[10px] text-zinc-600 dark:text-zinc-400">{{ $selectedCustomer->kode_member }}</span>
                    </div>
                    <div class="flex items-center justify-between text-[11px] font-mono tabular-nums">
                        <span class="text-emerald-700 dark:text-emerald-400 font-semibold">Poin: {{ number_format($selectedCustomer->poin) }} poin</span>
                        <span class="text-zinc-600 dark:text-zinc-400">Sisa Limit Bon: Rp {{ number_format($selectedCustomer->sisa_limit_kredit, 0, ',', '.') }}</span>
                    </div>
                    @if($selectedCustomer->poin > 0 && !empty($cart))
                    <label for="pos-use-points" class="flex items-center gap-2 pt-1 border-t border-zinc-200 dark:border-zinc-700 cursor-pointer text-[11px] text-zinc-700 dark:text-zinc-300">
                        <input id="pos-use-points" type="checkbox" wire:model.live="usePoints" class="rounded border-zinc-300 dark:border-zinc-600 accent-emerald-700 text-emerald-700 focus:ring-emerald-600" />
                        <span>Tukar poin (1 poin = Rp 100)</span>
                    </label>
                    @endif
                </div>
                @else
                <div class="relative">
                    <input
                        type="text"
                        aria-label="Cari pelanggan atau member"
                        wire:model.live.debounce.250ms="customerSearch"
                        placeholder="Cari nama / kode member / HP..."
                        class="w-full py-1.5 px-2.5 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-500 dark:placeholder:text-zinc-400" />
                    @if($customerResults->isNotEmpty())
                    <div class="absolute left-0 right-0 z-30 mt-1 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-lg shadow-lg max-h-40 overflow-y-auto divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach($customerResults as $cust)
                        <button type="button" wire:click="selectCustomer('{{ $cust->id }}')" class="w-full text-left p-2 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-xs flex justify-between items-center">
                            <div>
                                <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $cust->nama }}</div>
                                <div class="text-[10px] font-mono text-zinc-600 dark:text-zinc-400">{{ $cust->kode_member }} &bull; {{ $cust->poin }} poin</div>
                            </div>
                            <span class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">Pilih</span>
                        </button>
                        @endforeach
                    </div>
                    @endif
                </div>
                @endif
            </div>

            <!-- Card Utama Total Tagihan -->
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 p-4 shadow-xs space-y-4">
                <div class="text-center pb-3 border-b border-zinc-200 dark:border-zinc-800">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">Total Tagihan</div>
                    <div class="text-3xl font-black font-mono tabular-nums text-zinc-900 dark:text-zinc-100 mt-1">
                        Rp {{ number_format($grandTotal, 0, ',', '.') }}
                    </div>
                </div>

                <!-- Rincian Biaya -->
                <div class="space-y-2 text-xs">
                    <div class="flex items-center justify-between text-zinc-600 dark:text-zinc-400">
                        <span>Subtotal Kotor</span>
                        <span class="font-mono tabular-nums">Rp {{ number_format($subtotal, 0, ',', '.') }}</span>
                    </div>
                    @if($totalDiskon > 0)
                    <div class="flex items-center justify-between text-rose-600 dark:text-rose-400">
                        <span>Potongan Diskon</span>
                        <span class="font-mono tabular-nums">- Rp {{ number_format($totalDiskon, 0, ',', '.') }}</span>
                    </div>
                    @endif
                    @if($potonganPoin > 0)
                    <div class="flex items-center justify-between text-emerald-700 dark:text-emerald-400">
                        <span>Tukar Poin ({{ $poinDipakai }} poin)</span>
                        <span class="font-mono tabular-nums">- Rp {{ number_format($potonganPoin, 0, ',', '.') }}</span>
                    </div>
                    @endif
                    <div class="flex items-center justify-between text-zinc-600 dark:text-zinc-400 text-[11px] pt-1 border-t border-zinc-100 dark:border-zinc-800">
                        <span>Total Barang</span>
                        <span class="font-mono tabular-nums">{{ count($cart) }} item ({{ collect($cart)->sum('qty') }} pcs)</span>
                    </div>
                </div>

                <!-- Tombol Eksekusi Pembayaran Kasir -->
                <div class="pt-2 space-y-2">
                    <button
                        type="button"
                        wire:click="openPayment"
                        @disabled(empty($cart) || ! $activeShift)
                        class="w-full min-h-11 py-3 px-4 rounded-lg text-sm font-bold text-white bg-emerald-700 hover:bg-emerald-800 disabled:opacity-50 disabled:cursor-not-allowed transition flex items-center justify-center gap-2 shadow-xs">
                        <flux:icon name="banknotes" class="size-4" />
                        <span>Bayar Transaksi</span>
                        <kbd class="px-1.5 py-0.5 rounded bg-emerald-800/70 font-mono text-[11px]">F8</kbd>
                    </button>

                    @if(! $activeShift)
                    <div class="text-[11px] text-amber-700 dark:text-amber-400 font-medium text-center">
                        Buka shift kasir terlebih dahulu sebelum memproses transaksi.
                    </div>
                    @endif
                </div>
            </div>

            <!-- Card Status Laci Kasir & Shift -->
            <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 p-3.5 shadow-xs space-y-3">
                <div class="flex items-center justify-between pb-2 border-b border-zinc-100 dark:border-zinc-800">
                    <div class="flex items-center gap-1.5 font-bold text-xs text-zinc-800 dark:text-zinc-200 uppercase tracking-wide">
                        <flux:icon name="inbox-stack" class="size-4 text-zinc-600 dark:text-zinc-400" />
                        <span>Laci Kasir (Shift)</span>
                    </div>
                    @if($activeShift)
                    <span class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">Aktif ({{ $activeShift->nama_petugas_display }})</span>
                    @else
                    <span class="text-[11px] font-semibold text-amber-700 dark:text-amber-400">Belum Buka</span>
                    @endif
                </div>

                @if($activeShift)
                <div class="space-y-1.5 text-xs">
                    <div class="flex justify-between text-zinc-600 dark:text-zinc-400">
                        <span>Modal Awal:</span>
                        <span class="font-mono tabular-nums font-bold text-zinc-800 dark:text-zinc-200">Rp {{ number_format($saldoAwal, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-zinc-600 dark:text-zinc-400">
                        <span>Penjualan Tunai:</span>
                        <span class="font-mono tabular-nums font-bold text-emerald-700 dark:text-emerald-400">+ Rp {{ number_format($totalPenjualanShift, 0, ',', '.') }}</span>
                    </div>
                    @if($totalPengeluaranShift > 0)
                    <div class="flex justify-between text-zinc-600 dark:text-zinc-400">
                        <span>Pengeluaran Kas:</span>
                        <span class="font-mono tabular-nums font-bold text-rose-600 dark:text-rose-400">- Rp {{ number_format($totalPengeluaranShift, 0, ',', '.') }}</span>
                    </div>
                    @endif
                    <div class="pt-2 border-t border-dashed border-zinc-200 dark:border-zinc-700 flex justify-between items-baseline">
                        <span class="text-xs font-bold text-zinc-700 dark:text-zinc-300">Kas Saat Ini:</span>
                        <span class="text-base font-mono tabular-nums font-black text-emerald-700 dark:text-emerald-400">Rp {{ number_format($saldoKasSaatIni, 0, ',', '.') }}</span>
                    </div>
                </div>
                @else
                <div class="text-xs text-zinc-600 dark:text-zinc-400">
                    <p class="leading-relaxed">Shift kasir belum dibuka. Gunakan tombol <strong>Buka Shift Kasir</strong> di atas untuk memulai.</p>
                </div>
                @endif
            </div>

            <!-- Panduan Hotkey Keyboard POS -->
            <div class="bg-zinc-50 dark:bg-zinc-800/40 rounded-xl border border-zinc-200 dark:border-zinc-800 p-3 text-xs text-zinc-600 dark:text-zinc-400 space-y-1.5">
                <div class="font-bold text-[11px] text-zinc-700 dark:text-zinc-300 uppercase tracking-wide">Tombol Pintas Keyboard</div>
                <div class="grid grid-cols-2 gap-x-2 gap-y-1.5 text-[11px]">
                    <div class="flex items-center gap-1.5"><kbd class="px-1.5 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 font-mono font-bold text-zinc-900 dark:text-zinc-100">Enter</kbd><span>Scan barcode</span></div>
                    <div class="flex items-center gap-1.5"><kbd class="px-1.5 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 font-mono font-bold text-zinc-900 dark:text-zinc-100">F2</kbd><span>Cari manual</span></div>
                    <div class="flex items-center gap-1.5"><kbd class="px-1.5 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 font-mono font-bold text-emerald-700 dark:text-emerald-400">F8</kbd><span>Pembayaran</span></div>
                    <div class="flex items-center gap-1.5"><kbd class="px-1.5 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 font-mono font-bold text-rose-600 dark:text-rose-400">F9</kbd><span>Kosongkan</span></div>
                    <div class="flex items-center gap-1.5"><kbd class="px-1.5 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 font-mono font-bold text-zinc-900 dark:text-zinc-100">F10</kbd><span>Tutup Shift</span></div>
                </div>
            </div>

        </div>

    </div>

    <!-- MODAL PEMBAYARAN KASIR (Payment Modal F8) -->
    <flux:modal wire:model="showPaymentModal" class="md:w-[480px] space-y-4">
        <div>
            <div class="flex items-center gap-2">
                <flux:icon name="banknotes" class="size-5 text-emerald-600 dark:text-emerald-400" />
                <flux:heading size="lg">Pembayaran Transaksi</flux:heading>
            </div>
            <flux:subheading>Masukkan uang tunai yang diterima dari pelanggan.</flux:subheading>
        </div>

        <!-- Box Total Tagihan -->
        <div class="p-3.5 rounded bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-center space-y-0.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Total Yang Harus Dibayar</div>
            <div class="text-2xl font-black text-zinc-900 dark:text-zinc-100 font-mono">
                Rp {{ number_format($grandTotal, 0, ',', '.') }}
            </div>
        </div>

        <!-- Pilihan Metode Pembayaran -->
        <div class="space-y-1.5">
            <span class="block text-xs font-semibold text-zinc-700 dark:text-zinc-300">Metode Pembayaran:</span>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 text-xs">
                @foreach(['cash' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer', 'tempo' => 'Bon / Tempo'] as $mKey => $mLabel)
                <button
                    type="button"
                    wire:click="$set('paymentMethod', '{{ $mKey }}')"
                    class="min-h-10 py-2 px-2 rounded-lg border font-semibold transition {{ $paymentMethod === $mKey ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900 border-zinc-900 dark:border-zinc-100' : 'bg-zinc-100 dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700' }}">
                    {{ $mLabel }}
                </button>
                @endforeach
            </div>
        </div>

        @php
        $kasTersediaKembalian = max(0, (float) $saldoKasSaatIni);
        $kembalianPreview = $paymentMethod === 'cash' ? max(0, round((float) $nominalBayar - $grandTotal, 2)) : 0;
        $kembalianMelebihiKas = $paymentMethod === 'cash' && $kembalianPreview > 0 && $kembalianPreview > $kasTersediaKembalian;
        @endphp

        @if($paymentMethod === 'cash')
        <!-- Tombol Pecahan Cepat Tunai -->
        <div class="space-y-1">
            <span class="block text-xs font-semibold text-zinc-700 dark:text-zinc-300">Pecahan Cepat:</span>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5">
                <button
                    type="button"
                    wire:click="setNominalBayar({{ $grandTotal }})"
                    class="min-h-10 py-1.5 px-2 rounded-lg border border-emerald-300 dark:border-emerald-700 bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 text-xs font-bold text-emerald-800 dark:text-emerald-200 transition">
                    Uang Pas
                </button>
                @php
                $fractions = [10000, 20000, 50000, 100000, 200000];
                @endphp
                @foreach($fractions as $frac)
                @if($frac >= $grandTotal || $grandTotal > 50000)
                <button
                    type="button"
                    wire:click="setNominalBayar({{ $frac }})"
                    class="min-h-10 py-1.5 px-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-xs font-mono tabular-nums font-medium text-zinc-800 dark:text-zinc-200 transition">
                    Rp {{ number_format($frac, 0, ',', '.') }}
                </button>
                @endif
                @endforeach
            </div>
        </div>

        <!-- Input Nominal Bayar -->
        <div class="space-y-1">
            <div class="flex items-center justify-between text-xs">
                <label for="pos-nominal-bayar" class="font-semibold text-zinc-700 dark:text-zinc-300">Nominal Tunai Diterima (Rp):</label>
                <span class="font-mono tabular-nums text-[11px] text-zinc-600 dark:text-zinc-400">
                    Maks. Kembalian Laci: <strong class="text-zinc-800 dark:text-zinc-200">Rp {{ number_format($kasTersediaKembalian, 0, ',', '.') }}</strong>
                </span>
            </div>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center font-bold text-zinc-500 dark:text-zinc-400 font-mono text-sm">Rp</span>
                <input
                    id="pos-nominal-bayar"
                    type="number"
                    wire:model.live.debounce.250ms="nominalBayar"
                    min="{{ $grandTotal }}"
                    step="1000"
                    class="w-full py-2.5 pl-10 pr-4 text-xl font-mono tabular-nums font-bold rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400"
                    placeholder="0"
                    autofocus />
            </div>
        </div>

        <!-- Box Kembalian -->
        <div class="p-3 rounded-lg {{ (float)$nominalBayar >= $grandTotal && ! $kembalianMelebihiKas ? 'bg-zinc-50 dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800' }} flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider {{ (float)$nominalBayar >= $grandTotal && ! $kembalianMelebihiKas ? 'text-zinc-700 dark:text-zinc-300' : 'text-rose-700 dark:text-rose-300' }}">
                {{ (float)$nominalBayar >= $grandTotal ? 'Kembalian:' : 'Uang Kurang:' }}
            </span>
            <span class="text-xl font-black font-mono tabular-nums {{ (float)$nominalBayar >= $grandTotal && ! $kembalianMelebihiKas ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                Rp {{ number_format(abs((float)$nominalBayar - $grandTotal), 0, ',', '.') }}
            </span>
        </div>

        @if($kembalianMelebihiKas)
        <div class="p-3 rounded border border-rose-300 dark:border-rose-700 bg-rose-50 dark:bg-rose-950/40 text-xs text-rose-700 dark:text-rose-300 space-y-1">
            <div class="font-bold">Kas laci tidak mencukupi untuk kembalian!</div>
            <div>
                Kembalian <strong class="font-mono">Rp {{ number_format($kembalianPreview, 0, ',', '.') }}</strong> melebihi saldo laci <strong class="font-mono">Rp {{ number_format($kasTersediaKembalian, 0, ',', '.') }}</strong>.
                Gunakan <strong>Uang Pas</strong> (<span class="font-mono">Rp {{ number_format($grandTotal, 0, ',', '.') }}</span>) atau nominal maksimal <span class="font-mono font-bold">Rp {{ number_format($grandTotal + $kasTersediaKembalian, 0, ',', '.') }}</span>.
            </div>
        </div>
        @endif
        @elseif($paymentMethod === 'tempo')
        @if($selectedCustomer)
        <div class="p-3 rounded border {{ $selectedCustomer->sisa_limit_kredit >= $grandTotal && $selectedCustomer->limit_kredit > 0 ? 'bg-amber-50 dark:bg-amber-950/30 border-amber-300 dark:border-amber-700' : 'bg-rose-50 dark:bg-rose-950/30 border-rose-300 dark:border-rose-700' }} text-xs space-y-1 font-mono">
            <div class="font-bold text-zinc-900 dark:text-zinc-100">Bon Member: {{ $selectedCustomer->nama }}</div>
            <div class="flex justify-between">
                <span>Sisa Limit Kredit:</span>
                <span class="font-bold">Rp {{ number_format($selectedCustomer->sisa_limit_kredit, 0, ',', '.') }}</span>
            </div>
            @if($selectedCustomer->limit_kredit <= 0 || $selectedCustomer->sisa_limit_kredit < $grandTotal)
                    <div class="text-rose-600 dark:text-rose-400 font-sans font-semibold pt-1">
                    Limit kredit tidak mencukupi untuk transaksi bon ini.
        </div>
        @endif
</div>
@else
<div class="p-3 rounded border border-rose-300 dark:border-rose-700 bg-rose-50 dark:bg-rose-950/30 text-xs text-rose-700 dark:text-rose-300">
    Pembayaran <strong>Bon / Tempo</strong> wajib memilih Pelanggan / Member terlebih dahulu di panel sebelah kanan.
</div>
@endif
@elseif($paymentMethod === 'qris')
@if($manualQris['enabled'] && $manualQris['payload'])
<div class="p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 space-y-2.5 text-center">
    @if($manualQris['merchant_name'])
    <div class="text-[11px] font-bold uppercase tracking-wide text-zinc-700 dark:text-zinc-300">
        {{ $manualQris['merchant_name'] }}
    </div>
    @endif

    <div
        wire:key="pos-qris-{{ md5($manualQris['payload']) }}"
        x-data="{ payload: @js($manualQris['payload']) }"
        x-init="$nextTick(() => { if (payload && typeof window.renderQrisQr === 'function') window.renderQrisQr($refs.qrBox, payload); })"
        class="inline-block p-2 bg-white rounded-lg border border-zinc-200 mx-auto">
        <div x-ref="qrBox" class="w-44 h-44 flex items-center justify-center text-[11px] text-zinc-500">Memuat QRIS...</div>
    </div>

    <div class="text-lg font-black font-mono tabular-nums text-zinc-900 dark:text-zinc-100">
        Rp {{ number_format($grandTotal, 0, ',', '.') }}
    </div>

    @if($manualQris['is_static'])
    <div class="p-2 rounded bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-[11px] text-amber-800 dark:text-amber-300">
        {{ $manualQris['fallback_used'] ? 'Mode dinamis gagal, memakai QRIS statis.' : 'Mode QRIS Statis:' }} Pelanggan perlu input nominal manual.
    </div>
    @endif

    <div class="p-2 rounded bg-zinc-100 dark:bg-zinc-900 text-[11px] text-zinc-700 dark:text-zinc-300">
        Pastikan dana sudah masuk di HP / Soundbox toko sebelum menekan konfirmasi selesai.
    </div>

    <div class="text-left">
        <label for="pos-payment-ref" class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1">Catatan / No. Referensi (opsional)</label>
        <input id="pos-payment-ref" type="text" wire:model="paymentReference" maxlength="100" placeholder="Contoh: 4 digit RRN / nama pengirim" class="w-full py-1.5 px-2.5 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100" />
    </div>
</div>
@elseif($midtransConfigured)
@if($midtransOrderId)
<div @if($showPaymentModal && $midtransStatus==='pending') wire:poll.3s="checkMidtransStatus" @endif class="p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 text-center space-y-2.5">
    <div class="flex items-center justify-between text-[11px] font-mono">
        <span class="text-zinc-600 dark:text-zinc-400">No. Tagihan: <strong class="text-zinc-900 dark:text-zinc-100">{{ $midtransOrderId }}</strong></span>
        <span class="px-1.5 py-0.5 rounded font-bold uppercase {{ $midtransStatus === 'pending' ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' }}">
            {{ $midtransStatus ?: 'pending' }}
        </span>
    </div>

    @if($midtransQrUrl)
    <div class="inline-block p-2 bg-white rounded-lg border border-zinc-200 mx-auto">
        <img src="{{ $midtransQrUrl }}" alt="QRIS Midtrans" class="w-44 h-44 mx-auto object-contain" />
    </div>
    @endif

    @if($midtransQrString)
    <div
        data-code="{{ $midtransQrString }}"
        x-data="{
        copiedQr: false,
        async copyQr() {
            const text = this.$root?.dataset?.code || '';
            if (!text) return;

            if (navigator.clipboard?.writeText) {
                try {
                    await navigator.clipboard.writeText(text);
                    this.markCopied();
                    return;
                } catch {}
            }

            const el = document.createElement('textarea');
            el.value = text;
            el.setAttribute('readonly', '');
            el.style.position = 'fixed';
            el.style.opacity = '0';
            document.body.appendChild(el);
            el.select();
            document.execCommand('copy');
            document.body.removeChild(el);
            this.markCopied();
        },
        markCopied() {
            this.copiedQr = true;
            setTimeout(() => { this.copiedQr = false; }, 2000);
        }
    }" class="text-[11px]">
        <button type="button" @click="copyQr()" class="text-emerald-700 dark:text-emerald-400 hover:underline font-mono">
            <span x-show="!copiedQr">Salin Kode QR</span>
            <span x-show="copiedQr" x-cloak class="text-emerald-700 dark:text-emerald-400 font-bold">Kode QR Tersalin!</span>
        </button>
    </div>
    @endif

    <div class="flex items-center justify-center gap-2 pt-1">
        <flux:button type="button" wire:click="checkMidtransStatus" variant="primary" size="xs" icon="arrow-path">
            Cek Status Bayar
        </flux:button>
        <flux:button type="button" wire:click="cancelMidtransQris" variant="subtle" size="xs">
            Batalkan QRIS
        </flux:button>
    </div>
</div>
@else
<div class="p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 space-y-2.5 text-xs">
    <div class="text-zinc-700 dark:text-zinc-200">
        Klik tombol di bawah untuk membuat kode <strong>QRIS Otomatis</strong> sebesar <strong class="font-mono">Rp {{ number_format($grandTotal, 0, ',', '.') }}</strong>, atau konfirmasi manual jika memakai QRIS statis.
    </div>
    <flux:button type="button" wire:click="generateMidtransQris" variant="primary" size="sm" icon="qr-code" class="w-full">
        Buat QRIS Otomatis
    </flux:button>
</div>
@endif
@else
<div class="p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 text-xs text-zinc-700 dark:text-zinc-200 space-y-1">
    <div>Konfirmasi pembayaran <strong>QRIS</strong> sebesar <strong class="font-mono">Rp {{ number_format($grandTotal, 0, ',', '.') }}</strong> secara manual.</div>
    <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Gunakan QRIS toko lalu konfirmasi manual setelah pembayaran diterima.</div>
</div>
@endif
@else
<div class="p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 text-xs text-zinc-700 dark:text-zinc-200">
    Pastikan pembayaran non-tunai (<strong>{{ strtoupper($paymentMethod) }}</strong>) sebesar <strong class="font-mono">Rp {{ number_format($grandTotal, 0, ',', '.') }}</strong> sudah masuk sebelum menyimpan transaksi.
</div>
@endif

<!-- Tombol Aksi Modal Pembayaran -->
<div class="flex items-center justify-end gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-800">
    <flux:button type="button" wire:click="closePaymentModal" variant="subtle" size="sm">
        Batal (Esc)
    </flux:button>
    <flux:button
        type="button"
        wire:click="processTransaction"
        variant="primary"
        size="sm"
        class="bg-emerald-700 hover:bg-emerald-800 text-white"
        icon="check-circle"
        :disabled="! $activeShift || ($paymentMethod === 'cash' && ((float)$nominalBayar < $grandTotal || $kembalianMelebihiKas)) || ($paymentMethod === 'tempo' && (! $selectedCustomer || $selectedCustomer->limit_kredit <= 0 || $selectedCustomer->sisa_limit_kredit < $grandTotal))">
        Simpan & Cetak Struk
    </flux:button>
</div>
</flux:modal>

<!-- MODAL CETAK STRUK PEMBAYARAN (Receipt Modal) -->
<flux:modal wire:model="showReceiptModal" class="md:w-[440px] space-y-4">
    <div class="no-print">
        <div class="flex items-center gap-2">
            <flux:icon name="printer" class="size-5 text-emerald-600 dark:text-emerald-400" />
            <flux:heading size="lg">Struk Transaksi Selesai</flux:heading>
        </div>
        <flux:subheading>Transaksi berhasil dibukukan. Struk kasir siap dicetak.</flux:subheading>
    </div>

    @if($lastSale)
    @php $storeProfile = \App\Models\StoreProfile::getProfile(); @endphp

    <!-- Area Preview / Cetak Struk (Thermal 58mm/80mm) -->
    <div id="receipt-print-area" class="p-4 bg-white text-zinc-900 border border-dashed border-zinc-300 rounded shadow-inner font-mono text-xs leading-relaxed space-y-2">
        <!-- Header Toko -->
        <div class="text-center space-y-0.5 pb-2 border-b border-dashed border-zinc-400">
            <div class="text-base font-bold tracking-wider">{{ $storeProfile->nama_toko }}</div>
            @if($storeProfile->slogan)
            <div class="text-[10px] text-zinc-600">{{ $storeProfile->slogan }}</div>
            @endif
            <div class="text-[10px] text-zinc-500">{{ $storeProfile->alamat }} {{ filled($storeProfile->telepon) ? '- Telp: '.$storeProfile->telepon : '' }}</div>
        </div>

        <!-- Info Transaksi -->
        <div class="text-[11px] space-y-0.5 pb-1 border-b border-dashed border-zinc-300">
            <div class="flex justify-between">
                <span>No. Transaksi:</span>
                <span class="font-bold">{{ $lastSale->no_transaksi }}</span>
            </div>
            <div class="flex justify-between">
                <span>Waktu:</span>
                <span>{{ $lastSale->waktu->format('d/m/Y H:i:s') }}</span>
            </div>
            <div class="flex justify-between">
                <span>Kasir:</span>
                <span>{{ $lastSale->nama_kasir_struk }}</span>
            </div>
            @if($lastSale->customer)
            <div class="flex justify-between">
                <span>Member:</span>
                <span>{{ $lastSale->customer->nama }}</span>
            </div>
            @endif
        </div>

        <!-- Daftar Item Belanja -->
        <div class="space-y-1.5 py-1 border-b border-dashed border-zinc-300">
            @foreach($lastSale->items as $item)
            <div>
                <div class="font-semibold">{{ $item->nama_produk }}</div>
                <div class="flex justify-between text-[11px] text-zinc-600">
                    <span>{{ $item->qty }} x {{ number_format($item->harga_satuan, 0, ',', '.') }}</span>
                    <span class="font-bold text-zinc-900">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                </div>
                @php
                $normalSubtotal = $item->qty * $item->harga_satuan;
                $hematItem = $normalSubtotal - $item->subtotal;
                @endphp
                @if($hematItem > 0)
                <div class="flex justify-between text-[10px] text-emerald-700 italic">
                    <span>* Diskon item</span>
                    <span>-Rp {{ number_format($hematItem, 0, ',', '.') }}</span>
                </div>
                @endif
            </div>
            @endforeach
        </div>

        <!-- Rincian Total, Bayar & Kembali -->
        <div class="space-y-1 pt-1 pb-2 border-b border-dashed border-zinc-400 text-xs">
            <div class="flex justify-between text-[11px] text-zinc-600">
                <span>Total Barang / Jumlah:</span>
                <span>{{ $lastSale->items->count() }} jenis ({{ $lastSale->items->sum('qty') }} pcs)</span>
            </div>
            @if($lastSale->potongan_poin > 0)
            <div class="flex justify-between text-[11px]">
                <span>Tukar Poin ({{ $lastSale->poin_dipakai }} poin)</span>
                <span>- Rp {{ number_format($lastSale->potongan_poin, 0, ',', '.') }}</span>
            </div>
            @endif
            <div class="flex justify-between font-bold text-sm">
                <span>TOTAL</span>
                <span>Rp {{ number_format($lastSale->total, 0, ',', '.') }}</span>
            </div>
            <div class="flex justify-between">
                <span>Bayar ({{ strtoupper($lastSale->metode_pembayaran ?? 'cash') }})</span>
                <span>Rp {{ number_format($lastSale->bayar, 0, ',', '.') }}</span>
            </div>
            @if($lastSale->status_pembayaran === 'piutang')
            <div class="flex justify-between font-bold">
                <span>Sisa Bon / Piutang</span>
                <span>Rp {{ number_format($lastSale->sisa_piutang, 0, ',', '.') }}</span>
            </div>
            @else
            <div class="flex justify-between font-bold">
                <span>Kembali</span>
                <span>Rp {{ number_format($lastSale->kembali, 0, ',', '.') }}</span>
            </div>
            @endif
            @if($lastSale->poin_didapat > 0)
            <div class="flex justify-between text-[10px] pt-1">
                <span>Poin Didapat:</span>
                <span>+{{ $lastSale->poin_didapat }} poin</span>
            </div>
            @endif
        </div>

        <!-- Footer Struk -->
        <div class="text-center text-[10px] text-zinc-500 pt-2 space-y-0.5">
            <div>*** TERIMA KASIH ATAS KUNJUNGAN ANDA ***</div>
            <div>{{ $storeProfile->footer_struk ?: 'Barang yang sudah dibeli tidak dapat ditukar/dikembalikan' }}</div>
        </div>
    </div>
    @endif

    <!-- Tombol Aksi Modal Struk -->
    @php
    $receiptProfile = $storeProfile ?? \App\Models\StoreProfile::getProfile();
    $defaultPaper = $receiptProfile->ukuran_kertas ?? '80mm';
    $hasEscPos = filled($receiptProfile->escpos_printer_name);
    @endphp
    <div class="no-print space-y-3 pt-2 border-t border-zinc-200 dark:border-zinc-800">
        <div class="flex items-center justify-between text-xs text-zinc-600 dark:text-zinc-400">
            <label for="pos-paper-size" class="font-medium">Ukuran Kertas Thermal:</label>
            <select id="pos-paper-size" class="text-xs bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 rounded-lg px-2.5 py-1.5 font-medium text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400">
                <option value="80mm" @selected($defaultPaper==='80mm' )>Thermal 80mm (Standar Kasir)</option>
                <option value="58mm" @selected($defaultPaper==='58mm' )>Thermal 58mm (Kecil)</option>
            </select>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:button type="button" wire:click="closeReceiptModal" variant="subtle" size="sm" icon="arrow-path">
                Transaksi Baru
            </flux:button>
            <div class="flex flex-wrap items-center gap-2">
                <flux:button
                    type="button"
                    onclick="const s = document.getElementById('pos-paper-size')?.value || '{{ $defaultPaper }}'; window.printThermalReceipt('receipt-print-area', s);"
                    variant="{{ $hasEscPos ? 'subtle' : 'primary' }}"
                    size="sm"
                    class="{{ $hasEscPos ? '' : 'bg-emerald-700 hover:bg-emerald-800 text-white' }}"
                    icon="printer">
                    Print Standard
                </flux:button>
                @if($hasEscPos)
                <flux:button
                    type="button"
                    x-on:click="$wire.printEscPosReceipt(document.getElementById('pos-paper-size')?.value || '{{ $defaultPaper }}')"
                    wire:loading.attr="disabled"
                    variant="primary"
                    size="sm"
                    class="bg-emerald-700 hover:bg-emerald-800 text-white"
                    icon="printer">
                    Cetak ESC/POS
                </flux:button>
                @endif
            </div>
        </div>
    </div>
</flux:modal>

<!-- MODAL PENCARIAN MANUAL PRODUK (Search Modal F2) -->
<flux:modal wire:model="showSearchModal" class="md:w-[640px] space-y-3">
    <div>
        <div class="flex items-center gap-2">
            <flux:icon name="magnifying-glass" class="size-5 text-zinc-700 dark:text-zinc-300" />
            <flux:heading size="lg">Cari Produk Manual (F2)</flux:heading>
        </div>
        <flux:subheading>Gunakan jika barcode fisik barang rusak, kusam, atau tidak terbaca scanner.</flux:subheading>
    </div>

    <div>
        <flux:input
            wire:model.live.debounce.250ms="searchKeyword"
            placeholder="Ketik nama produk atau kode barcode..."
            icon="magnifying-glass"
            autofocus />
    </div>

    <!-- Hasil Pencarian -->
    <div class="max-h-72 overflow-y-auto divide-y divide-zinc-200 dark:divide-zinc-800 border border-zinc-200 dark:border-zinc-800 rounded-lg">
        @forelse($searchResults as $prod)
        <div class="p-2.5 flex items-center justify-between hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition">
            <div>
                <div class="font-semibold text-zinc-900 dark:text-zinc-100 text-xs">
                    {{ $prod->nama }}
                </div>
                <div class="flex items-center gap-2 text-[11px] text-zinc-600 dark:text-zinc-400 font-mono">
                    <span>{{ $prod->kode_produk }}</span>
                    <span>&bull;</span>
                    <span>{{ $prod->satuan }}</span>
                    <span>&bull;</span>
                    <span class="{{ $prod->stok > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        Stok: {{ $prod->stok }}
                    </span>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span class="font-bold text-xs text-zinc-900 dark:text-zinc-100 font-mono tabular-nums">
                    Rp {{ number_format($prod->harga_retail, 0, ',', '.') }}
                </span>
                <button
                    type="button"
                    wire:click="selectProduct('{{ $prod->id }}')"
                    @disabled($prod->stok <= 0)
                        class="min-h-9 px-3 py-1 rounded-lg text-xs font-semibold text-white bg-emerald-700 hover:bg-emerald-800 disabled:opacity-50 transition">
                        Pilih
                </button>
            </div>
        </div>
        @empty
        <div class="py-6 text-center text-xs text-zinc-600 dark:text-zinc-400">
            @if(empty($searchKeyword))
            Ketik nama barang atau kode produk di kolom pencarian.
            @else
            Tidak ditemukan produk dengan kata kunci "<strong>{{ $searchKeyword }}</strong>".
            @endif
        </div>
        @endforelse
    </div>

    <div class="flex justify-end pt-1">
        <flux:button type="button" wire:click="closeSearchModal" variant="subtle" size="sm">
            Tutup (Esc)
        </flux:button>
    </div>
</flux:modal>

<!-- MODAL PANDUAN SCANNER KAMERA HP (Barcode to PC) -->
<div
    x-show="showGuide"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="pos-guide-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/60 p-4"
    @keydown.window.escape="showGuide = false">
    <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 max-w-md w-full p-5 space-y-4 shadow-xl">
        <div class="flex items-center justify-between pb-2 border-b border-zinc-200 dark:border-zinc-800">
            <div class="flex items-center gap-2">
                <flux:icon name="device-phone-mobile" class="size-5 text-emerald-700 dark:text-emerald-400" />
                <h3 id="pos-guide-title" class="font-bold text-sm text-zinc-900 dark:text-zinc-100">Panduan Scanner Kamera HP</h3>
            </div>
            <button type="button" aria-label="Tutup panduan" @click="showGuide = false" class="size-8 inline-flex items-center justify-center rounded-lg text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-zinc-100 hover:bg-zinc-100 dark:hover:bg-zinc-800 text-lg font-bold">&times;</button>
        </div>

        <div class="text-xs text-zinc-700 dark:text-zinc-300 space-y-2 leading-relaxed">
            <p>
                1. Pastikan HP dan PC kasir terhubung pada <strong>jaringan Wi-Fi yang sama</strong>.
            </p>
            <p>
                2. Buka aplikasi <strong>Barcode to PC</strong> di Android / iOS.
            </p>
            <p>
                3. Arahkan kamera HP ke barcode barang. Hasil scan otomatis dikirim ke kolom pemindai kasir ini dan menekan Enter.
            </p>
            <p class="text-zinc-600 dark:text-zinc-400 text-[11px] pt-1 border-t border-zinc-100 dark:border-zinc-800">
                Mendukung juga scanner fisik USB/Bluetooth atau pencarian manual <kbd class="px-1 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 font-mono text-[10px]">F2</kbd>.
            </p>
        </div>

        <div class="flex justify-end">
            <button type="button" @click="showGuide = false" class="min-h-9 px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-zinc-800 dark:text-zinc-200 transition">
                Mengerti & Tutup
            </button>
        </div>
    </div>
</div>

<!-- MODAL BUKA SHIFT KASIR -->
<flux:modal wire:model="showOpenShiftModal" class="md:w-[460px] space-y-4">
    <div>
        <div class="flex items-center gap-2">
            <flux:icon name="lock-open" class="size-5 text-zinc-800 dark:text-zinc-200" />
            <flux:heading size="lg">Buka Shift Kasir Baru</flux:heading>
        </div>
        <flux:subheading>Tetapkan modal awal uang tunai di laci kasir sebelum melayani transaksi.</flux:subheading>
    </div>

    <div class="space-y-3">
        @if($isAdmin)
            @if($activeEmployees->isNotEmpty())
            <div class="space-y-1">
                <label for="shift-employee-select" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                    Pilih dari Master Karyawan (Opsional):
                </label>
                <select id="shift-employee-select" wire:model.live="selectedShiftEmployeeId" class="w-full py-2 px-3 text-xs font-medium rounded-lg border border-zinc-300 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100">
                    <option value="">-- Input Nama Manual --</option>
                    @foreach($activeEmployees as $emp)
                    <option value="{{ $emp->id }}">{{ $emp->nama }} ({{ $emp->jabatan?->nama_jabatan ?? 'Staff' }})</option>
                    @endforeach
                </select>
            </div>
            @endif

            <div class="space-y-1">
                <label for="shift-petugas-input" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                    Nama Pegawai / Kasir Bertugas: <span class="text-rose-500">*</span>
                </label>
                <input
                    id="shift-petugas-input"
                    type="text"
                    wire:model="namaPetugasInput"
                    placeholder="Contoh: Rina, Budi, Andi..."
                    class="w-full py-2 px-3 text-sm font-semibold rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-zinc-900 dark:focus-visible:ring-zinc-100"
                    autofocus>
                @error('namaPetugasInput')
                <p class="text-[11px] text-rose-600 dark:text-rose-400 font-medium">{{ $message }}</p>
                @enderror
            </div>
        @else
            <div class="p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 space-y-0.5">
                <div class="text-[11px] font-medium text-zinc-600 dark:text-zinc-400">Kasir Bertugas (Otomatis sesuai akun login)</div>
                <div class="text-sm font-bold text-zinc-900 dark:text-zinc-100">{{ $namaPetugasInput ?: auth()->user()->name }}</div>
            </div>
        @endif

        <div class="space-y-1">
            <span class="block text-xs font-semibold text-zinc-700 dark:text-zinc-300">Pilihan Cepat Modal Awal:</span>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5">
                <button
                    type="button"
                    wire:click="setSaldoAwalPreset(50000)"
                    class="min-h-9 py-1.5 px-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-xs font-semibold text-zinc-800 dark:text-zinc-200 transition">
                    50rb
                </button>
                <button
                    type="button"
                    wire:click="setSaldoAwalPreset(100000)"
                    class="min-h-9 py-1.5 px-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-xs font-semibold text-zinc-800 dark:text-zinc-200 transition">
                    100rb
                </button>
                <button
                    type="button"
                    wire:click="setSaldoAwalPreset(200000)"
                    class="min-h-9 py-1.5 px-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-xs font-semibold text-zinc-800 dark:text-zinc-200 transition">
                    200rb
                </button>
                <button
                    type="button"
                    wire:click="setSaldoAwalPreset(500000)"
                    class="min-h-9 py-1.5 px-2 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-xs font-semibold text-zinc-800 dark:text-zinc-200 transition">
                    500rb
                </button>
            </div>
        </div>

        <div class="space-y-1">
            <label for="shift-saldo-awal" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Nominal Modal Awal Laci (Rp):</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center font-bold text-zinc-500 dark:text-zinc-400 font-mono text-sm">Rp</span>
                <input
                    id="shift-saldo-awal"
                    type="number"
                    wire:model="saldoAwalInput"
                    min="0"
                    step="1000"
                    class="w-full py-2.5 pl-10 pr-4 text-xl font-mono tabular-nums font-bold rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-zinc-900 dark:focus-visible:ring-zinc-100"
                    placeholder="0">
            </div>
        </div>

        <div class="space-y-1">
            <label for="shift-catatan-open" class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Catatan Pembukaan (Opsional):</label>
            <input
                id="shift-catatan-open"
                type="text"
                wire:model="catatanShift"
                placeholder="Contoh: Shift pagi kasir A"
                class="w-full py-1.5 px-3 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100">
        </div>
    </div>

    <div class="flex items-center justify-end gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-800">
        <flux:button type="button" wire:click="$set('showOpenShiftModal', false)" variant="subtle">
            Batal
        </flux:button>
        <flux:button type="button" wire:click="openShift" variant="primary">
            Buka Shift Sekarang
        </flux:button>
    </div>
</flux:modal>

<!-- MODAL TUTUP SHIFT & SETTLEMENT KASIR -->
<flux:modal wire:model="showCloseShiftModal" class="md:w-[500px] space-y-4">
    <div>
        <div class="flex items-center gap-2">
            <flux:icon name="arrow-right-start-on-rectangle" class="size-5 text-rose-600 dark:text-rose-400" />
            <flux:heading size="lg">Tutup Shift & Rekapitulasi Kasir</flux:heading>
        </div>
        <flux:subheading>Hitung uang fisik di laci kasir dan bandingkan dengan perhitungan sistem.</flux:subheading>
    </div>

    <!-- Rekapitulasi Perhitungan Sistem Kasir -->
    <div class="p-3.5 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 space-y-2 text-xs">
        <div class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 pb-1 border-b border-zinc-200 dark:border-zinc-700">
            Data Perhitungan Sistem
        </div>
        <div class="flex justify-between text-zinc-600 dark:text-zinc-400">
            <span>Modal Awal Laci:</span>
            <span class="font-mono tabular-nums font-bold text-zinc-800 dark:text-zinc-200">Rp {{ number_format($saldoAwal, 0, ',', '.') }}</span>
        </div>
        <div class="flex justify-between text-zinc-600 dark:text-zinc-400">
            <span>Total Penjualan Tunai:</span>
            <span class="font-mono tabular-nums font-bold text-emerald-700 dark:text-emerald-400">+ Rp {{ number_format($totalPenjualanShift, 0, ',', '.') }}</span>
        </div>
        @if($totalPengeluaranShift > 0)
        <div class="flex justify-between text-zinc-600 dark:text-zinc-400">
            <span>Total Pengeluaran Kas:</span>
            <span class="font-mono tabular-nums font-bold text-rose-600 dark:text-rose-400">- Rp {{ number_format($totalPengeluaranShift, 0, ',', '.') }}</span>
        </div>
        @endif
        <div class="pt-2 border-t border-dashed border-zinc-300 dark:border-zinc-600 flex justify-between items-baseline font-bold text-sm">
            <span class="text-zinc-800 dark:text-zinc-200">Kas Seharusnya di Laci:</span>
            <span class="font-mono tabular-nums text-zinc-900 dark:text-zinc-100 font-black">Rp {{ number_format($saldoKasSaatIni, 0, ',', '.') }}</span>
        </div>
    </div>

    <!-- Input Fisik Laci Kasir -->
    <div class="space-y-3">
        <div class="space-y-1">
            <label for="shift-saldo-fisik" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Total Uang Fisik di Laci Kasir (Rp):</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center font-bold text-zinc-500 dark:text-zinc-400 font-mono text-sm">Rp</span>
                <input
                    id="shift-saldo-fisik"
                    type="number"
                    wire:model.live.debounce.250ms="saldoFisikInput"
                    min="0"
                    step="1000"
                    class="w-full py-2.5 pl-10 pr-4 text-xl font-mono tabular-nums font-bold rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-zinc-900 dark:focus-visible:ring-zinc-100"
                    placeholder="0"
                    autofocus>
            </div>
        </div>

        @php
        $diffKas = (float) $saldoFisikInput - (float) $saldoKasSaatIni;
        @endphp

        <!-- Status Selisih Kas -->
        <div class="p-3 rounded-lg border text-xs flex items-center justify-between {{ $diffKas == 0 ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-300 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300' : ($diffKas > 0 ? 'bg-blue-50 dark:bg-blue-950/40 border-blue-300 dark:border-blue-800 text-blue-800 dark:text-blue-300' : 'bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-300') }}">
            <div>
                <span class="font-bold">STATUS REKONSILIASI:</span>
                <div class="text-[11px]">
                    @if($diffKas == 0)
                    Uang Pas / Seimbang
                    @elseif($diffKas > 0)
                    Surplus / Uang Fisik Lebih
                    @else
                    Defisit / Uang Fisik Kurang
                    @endif
                </div>
            </div>
            <div class="text-right">
                <div class="text-[10px] uppercase tracking-wider">Selisih Kas</div>
                <div class="text-base font-mono tabular-nums font-black">
                    {{ $diffKas > 0 ? '+' : '' }}Rp {{ number_format($diffKas, 0, ',', '.') }}
                </div>
            </div>
        </div>

        <div class="space-y-1">
            <label for="shift-catatan-close" class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Catatan Penutupan / Keterangan Selisih (Opsional):</label>
            <input
                id="shift-catatan-close"
                type="text"
                wire:model="catatanShift"
                placeholder="Contoh: Selisih uang receh pecahan 500"
                class="w-full py-1.5 px-3 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100">
        </div>
    </div>

    <div class="flex items-center justify-end gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-800">
        <flux:button type="button" wire:click="$set('showCloseShiftModal', false)" variant="subtle">
            Batal
        </flux:button>
        <flux:button type="button" wire:click="closeShift" variant="danger">
            Konfirmasi Tutup Shift & Cetak Rekap
        </flux:button>
    </div>
</flux:modal>

<!-- MODAL CETAK STRUK REKAPITULASI SHIFT KASIR -->
<flux:modal wire:model="showShiftReceiptModal" class="md:w-[460px] space-y-4">
    <div class="no-print">
        <div class="flex items-center gap-2">
            <flux:icon name="printer" class="size-5 text-zinc-800 dark:text-zinc-200" />
            <flux:heading size="lg">Rekapitulasi Penutupan Shift</flux:heading>
        </div>
        <flux:subheading>Shift kasir telah berhasil ditutup. Struk rekap laci kasir siap dicetak.</flux:subheading>
    </div>

    @if($lastClosedShift)
    @php $storeProfile = \App\Models\StoreProfile::getProfile(); @endphp
    <!-- Area Preview & Cetak Struk Rekap Shift Kasir (Thermal 58mm/80mm) -->
    <div id="shift-receipt-print-area" class="p-4 bg-white text-zinc-900 border border-dashed border-zinc-300 rounded shadow-inner font-mono text-xs leading-relaxed space-y-2">
        <!-- Header Toko -->
        <div class="text-center space-y-0.5 pb-2 border-b border-dashed border-zinc-400">
            <div class="text-base font-bold tracking-wider">{{ $storeProfile->nama_toko }}</div>
            <div class="text-[10px] text-zinc-600">REKAPITULASI SHIFT KASIR</div>
            <div class="text-[10px] text-zinc-500">{{ now()->translatedFormat('d F Y H:i') }}</div>
        </div>

        <!-- Detail Shift -->
        <div class="text-[11px] space-y-0.5 pb-1 border-b border-dashed border-zinc-300">
            <div class="flex justify-between">
                <span>ID Shift:</span>
                <span class="font-bold">#{{ $lastClosedShift->id }}</span>
            </div>
            <div class="flex justify-between">
                <span>Kasir:</span>
                <span class="font-bold">{{ $lastClosedShift->nama_petugas_display }}</span>
            </div>
            <div class="flex justify-between">
                <span>Waktu Buka:</span>
                <span>{{ $lastClosedShift->waktu_buka?->format('d/m/Y H:i') }}</span>
            </div>
            <div class="flex justify-between">
                <span>Waktu Tutup:</span>
                <span>{{ $lastClosedShift->waktu_tutup?->format('d/m/Y H:i') }}</span>
            </div>
        </div>

        <!-- Rincian Aliran Kas Laci -->
        <div class="space-y-1 py-1 border-b border-dashed border-zinc-300 text-xs">
            <div class="flex justify-between">
                <span>Modal Awal:</span>
                <span>Rp {{ number_format($lastClosedShift->saldo_awal, 0, ',', '.') }}</span>
            </div>
            <div class="flex justify-between">
                <span>Total Penjualan:</span>
                <span>Rp {{ number_format($lastClosedShift->total_penjualan, 0, ',', '.') }}</span>
            </div>
            <div class="flex justify-between">
                <span>Total Pengeluaran:</span>
                <span>Rp {{ number_format($lastClosedShift->total_pengeluaran, 0, ',', '.') }}</span>
            </div>
            <div class="pt-1 border-t border-dashed border-zinc-200 flex justify-between font-bold">
                <span>Kas Seharusnya:</span>
                <span>Rp {{ number_format($lastClosedShift->saldo_akhir_sistem, 0, ',', '.') }}</span>
            </div>
        </div>

        <!-- Hasil Fisik & Selisih -->
        <div class="space-y-1 py-1 border-b border-dashed border-zinc-400 text-xs">
            <div class="flex justify-between font-bold">
                <span>Uang Fisik di Laci:</span>
                <span>Rp {{ number_format($lastClosedShift->saldo_akhir_fisik, 0, ',', '.') }}</span>
            </div>
            <div class="flex justify-between font-bold">
                <span>Selisih (Fisik - Kas):</span>
                <span>{{ $lastClosedShift->selisih > 0 ? '+' : '' }}Rp {{ number_format($lastClosedShift->selisih, 0, ',', '.') }}</span>
            </div>
            <div class="flex justify-between text-[11px]">
                <span>Status Selisih Kas:</span>
                <span class="font-bold uppercase">{{ $lastClosedShift->status_selisih }}</span>
            </div>
            @if($lastClosedShift->catatan)
            <div class="text-[10px] text-zinc-600 pt-1">
                <span>Catatan: {{ $lastClosedShift->catatan }}</span>
            </div>
            @endif
        </div>

        <!-- Lembar Tanda Tangan Kasir & Supervisor -->
        <div class="pt-3 pb-1 grid grid-cols-2 text-center text-[10px] text-zinc-600">
            <div class="space-y-8">
                <div>Kasir Yang Menyerahkan</div>
                <div class="font-bold underline">{{ $lastClosedShift->nama_petugas_display }}</div>
            </div>
            <div class="space-y-8">
                <div>Pengelola / Keuangan</div>
                <div class="font-bold">( .................... )</div>
            </div>
        </div>

        <!-- Footer Struk Rekap -->
        <div class="text-center text-[10px] text-zinc-500 pt-2 border-t border-dashed border-zinc-300">
            <div>*** REKAP RESMI LACI KASIR ***</div>
        </div>
    </div>
    @endif

    <!-- Tombol Aksi Modal Rekap Shift -->
    @php $shiftPaper = ($storeProfile ?? \App\Models\StoreProfile::getProfile())->ukuran_kertas ?? '80mm'; @endphp
    <div class="no-print flex items-center justify-between pt-2 border-t border-zinc-200 dark:border-zinc-800">
        <flux:button type="button" wire:click="closeShiftReceiptModal" variant="subtle">
            Selesai & Buka Shift Baru
        </flux:button>
        <flux:button type="button" onclick="window.printThermalReceipt('shift-receipt-print-area', '{{ $shiftPaper }}')" variant="primary" icon="printer">
            Cetak Rekap Struk
        </flux:button>
    </div>
</flux:modal>

</div>