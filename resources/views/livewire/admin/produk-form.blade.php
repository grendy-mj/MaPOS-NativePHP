<div
    x-data
    @focus-barcode-input.window="setTimeout(() => document.getElementById('input-kode-produk')?.focus(), 50)"
    @focus-name-input.window="setTimeout(() => document.getElementById('input-nama-produk')?.focus(), 50)"
    class="max-w-4xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-zinc-200 dark:border-zinc-800">
        <div>
            <flux:heading size="xl" level="1">{{ $isEditing ? 'Perbaiki Data Produk' : 'Tambah Produk Baru' }}</flux:heading>
            <flux:subheading>Lengkapi identitas produk, barcode, harga beli & jual, serta alokasi stok etalase dan gudang.</flux:subheading>
        </div>
        <div>
            <flux:button href="{{ route('admin.produk.index') }}" variant="subtle" icon="arrow-left" wire:navigate>
                Kembali ke Daftar
            </flux:button>
        </div>
    </div>

    <form wire:submit="save" class="space-y-6">
        <!-- 1. Identitas Dasar & Barcode -->
        <flux:card class="space-y-4">
            <flux:heading size="lg">1. Barcode & Identitas Produk</flux:heading>
            <flux:separator />

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Golongan -->
                <div>
                    <label for="pf-golongan" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Golongan Produk *</label>
                    <select id="pf-golongan" wire:model.live="golongan_id" class="w-full text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100">
                        <option value="">-- Pilih Golongan --</option>
                        @foreach($golongans as $g)
                        <option value="{{ $g->id }}">{{ $g->kode_golongan }} - {{ $g->nama_golongan }}</option>
                        @endforeach
                    </select>
                    @error('golongan_id') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Satuan -->
                <div>
                    <label for="pf-satuan" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Satuan Produk *</label>
                    <input id="pf-satuan" type="text" wire:model="satuan" placeholder="pcs, bks, botol, pack, kg..." class="w-full text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />
                    @error('satuan') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Kode Barcode & Generator -->
                <div class="md:col-span-2 space-y-1">
                    <label for="input-kode-produk" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400">Kode Barcode / Kode Produk *</label>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input
                            id="input-kode-produk"
                            type="text"
                            wire:model.live.debounce.300ms="kode_produk"
                            @keydown.enter.prevent="document.getElementById('input-nama-produk')?.focus()"
                            placeholder="Scan barcode barang atau ketik kode produk..."
                            class="flex-1 font-mono text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400"
                            {{ !$isEditing ? 'autofocus' : '' }} />
                        <flux:button type="button" wire:click="generateInternalBarcode" variant="filled" icon="qr-code">
                            Buat Kode Internal
                        </flux:button>
                    </div>
                    @if($barcodeNotice)
                    <div class="flex items-center gap-1.5 text-xs font-mono {{ $barcodeNoticeType === 'warning' ? 'text-amber-700 dark:text-amber-400 font-semibold' : ($barcodeNoticeType === 'success' ? 'text-emerald-700 dark:text-emerald-400' : 'text-zinc-600 dark:text-zinc-400') }}">
                        @if($barcodeNoticeType === 'warning')
                        <flux:icon name="exclamation-triangle" class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                        @elseif($barcodeNoticeType === 'success')
                        <flux:icon name="check-circle" class="size-3.5 shrink-0 text-emerald-700 dark:text-emerald-400" />
                        @else
                        <flux:icon name="information-circle" class="size-3.5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                        @endif
                        <span>{{ $barcodeNotice }}</span>
                    </div>
                    @endif
                    @error('kode_produk') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Nama Produk (dengan saran salin harga dari produk serupa) -->
                <div
                    class="md:col-span-2 relative"
                    @click.outside="if ($wire.showNameSuggestions) $wire.dismissNameSuggestions()"
                    @keydown.escape="if ($wire.showNameSuggestions) $wire.dismissNameSuggestions()">
                    <label for="input-nama-produk" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Nama Produk Lengkap *</label>
                    <input
                        id="input-nama-produk"
                        type="text"
                        wire:model.live.debounce.250ms="nama"
                        autocomplete="off"
                        placeholder="Contoh: Indomie Mi Goreng Spesial 85g (ketik min. 2 huruf untuk salin harga produk serupa)"
                        class="w-full text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />

                    @if(! $isEditing && $showNameSuggestions && $templateResults->isNotEmpty())
                    <div class="absolute left-0 right-0 z-30 mt-1 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-lg shadow-lg max-h-64 overflow-y-auto divide-y divide-zinc-100 dark:divide-zinc-800">
                        <div class="px-3 py-1.5 bg-zinc-50 dark:bg-zinc-800/70 flex items-center justify-between text-[11px] text-zinc-600 dark:text-zinc-400">
                            <span>Klik produk untuk menyalin harga, grosir &amp; golongan:</span>
                            <button type="button" wire:click="dismissNameSuggestions" class="text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-zinc-100 font-semibold cursor-pointer">
                                Tutup
                            </button>
                        </div>
                        @foreach($templateResults as $tpl)
                        <button
                            type="button"
                            wire:key="tpl-{{ $tpl->id }}"
                            wire:click="applyTemplate('{{ $tpl->id }}')"
                            class="w-full text-left p-2.5 hover:bg-emerald-50/60 dark:hover:bg-zinc-800 transition flex items-center justify-between gap-3 text-xs cursor-pointer">
                            <div class="min-w-0">
                                <div class="font-bold text-zinc-900 dark:text-zinc-100 truncate">{{ $tpl->nama }}</div>
                                <div class="font-mono text-[11px] text-zinc-600 dark:text-zinc-400">
                                    {{ $tpl->kode_produk }} &bull; {{ $tpl->golongan->kode_golongan ?? '-' }} &bull; Beli Rp {{ number_format($tpl->harga_beli, 0, ',', '.') }} &bull; Jual Rp {{ number_format($tpl->harga_retail, 0, ',', '.') }}
                                </div>
                            </div>
                            <span class="text-[11px] font-mono text-emerald-700 dark:text-emerald-400 font-semibold shrink-0">
                                + Salin Harga
                            </span>
                        </button>
                        @endforeach
                    </div>
                    @endif

                    @if(! $isEditing && $copiedFromName)
                    <div class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium mt-1">
                        Harga &amp; kategori disalin dari <strong>{{ $copiedFromName }}</strong>, sesuaikan nama varian bila perlu.
                    </div>
                    @endif
                    @error('nama') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>
            </div>
        </flux:card>

        <!-- 2. Harga & Diskon -->
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading size="lg">2. Penetapan Harga & Diskon</flux:heading>
                @if($margin > 0)
                <span class="text-xs font-mono font-bold text-emerald-700 dark:text-emerald-400">Margin: +{{ $margin }}%</span>
                @endif
            </div>
            <flux:separator />

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                <!-- Harga Beli -->
                <div>
                    <label for="pf-harga-beli" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Harga Beli (Modal) *</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-xs text-zinc-600 dark:text-zinc-400">Rp</span>
                        <input id="pf-harga-beli" type="number" step="any" wire:model.live.debounce.400ms="harga_beli" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 pl-8 pr-3 py-2" />
                    </div>
                    @error('harga_beli') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Harga Retail -->
                <div>
                    <label for="pf-harga-retail" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Harga Jual Eceran *</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-xs text-zinc-600 dark:text-zinc-400">Rp</span>
                        <input id="pf-harga-retail" type="number" step="any" wire:model.live.debounce.400ms="harga_retail" class="w-full text-sm font-mono tabular-nums font-bold text-emerald-700 dark:text-emerald-400 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 pl-8 pr-3 py-2" />
                    </div>
                    @error('harga_retail') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Diskon -->
                <div>
                    <label for="pf-diskon" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Diskon Penjualan (%)</label>
                    <div class="relative">
                        <input id="pf-diskon" type="number" step="0.1" wire:model="diskon" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 pl-3 pr-7 py-2" />
                        <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-xs text-zinc-600 dark:text-zinc-400">%</span>
                    </div>
                    @error('diskon') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Grosir 1 -->
                <div class="space-y-1">
                    <label for="pf-g1" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400">Harga Grosir 1 &amp; Min. Beli</label>
                    <div class="grid grid-cols-5 gap-1.5">
                        <div class="relative col-span-3">
                            <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center text-xs text-zinc-600 dark:text-zinc-400">Rp</span>
                            <input id="pf-g1" type="number" step="any" wire:model="harga_grosir_1" placeholder="Harga" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 pl-7 pr-2 py-2 text-zinc-900 dark:text-zinc-100" />
                        </div>
                        <div class="relative col-span-2">
                            <input type="number" min="2" aria-label="Minimal beli Grosir 1" wire:model="min_qty_grosir_1" placeholder="Min. Beli" title="Minimal beli agar Harga Grosir 1 aktif" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-2 py-2 text-zinc-900 dark:text-zinc-100" />
                        </div>
                    </div>
                    @error('min_qty_grosir_1') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Grosir 2 -->
                <div class="space-y-1">
                    <label for="pf-g2" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400">Harga Grosir 2 &amp; Min. Beli</label>
                    <div class="grid grid-cols-5 gap-1.5">
                        <div class="relative col-span-3">
                            <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center text-xs text-zinc-600 dark:text-zinc-400">Rp</span>
                            <input id="pf-g2" type="number" step="any" wire:model="harga_grosir_2" placeholder="Harga" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 pl-7 pr-2 py-2 text-zinc-900 dark:text-zinc-100" />
                        </div>
                        <div class="relative col-span-2">
                            <input type="number" min="2" aria-label="Minimal beli Grosir 2" wire:model="min_qty_grosir_2" placeholder="Min. Beli" title="Minimal beli agar Harga Grosir 2 aktif" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-2 py-2 text-zinc-900 dark:text-zinc-100" />
                        </div>
                    </div>
                    @error('min_qty_grosir_2') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <!-- Grosir 3 -->
                <div class="space-y-1">
                    <label for="pf-g3" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400">Harga Grosir 3 &amp; Min. Beli</label>
                    <div class="grid grid-cols-5 gap-1.5">
                        <div class="relative col-span-3">
                            <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center text-xs text-zinc-600 dark:text-zinc-400">Rp</span>
                            <input id="pf-g3" type="number" step="any" wire:model="harga_grosir_3" placeholder="Harga" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 pl-7 pr-2 py-2 text-zinc-900 dark:text-zinc-100" />
                        </div>
                        <div class="relative col-span-2">
                            <input type="number" min="2" aria-label="Minimal beli Grosir 3" wire:model="min_qty_grosir_3" placeholder="Min. Beli" title="Minimal beli agar Harga Grosir 3 aktif" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-2 py-2 text-zinc-900 dark:text-zinc-100" />
                        </div>
                    </div>
                    @error('min_qty_grosir_3') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>
            </div>

            <!-- Periode Promo Diskon (Opsional) -->
            <div class="pt-3 border-t border-zinc-200 dark:border-zinc-800 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="pf-promo-mulai" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Promo Diskon Berlaku Mulai (Opsional)</label>
                    <input id="pf-promo-mulai" type="date" wire:model="promo_mulai" class="w-full text-xs font-mono rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />
                    <span class="text-[11px] text-zinc-600 dark:text-zinc-400">Kosongkan jika diskon berlaku terus tanpa jadwal.</span>
                </div>
                <div>
                    <label for="pf-promo-sampai" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Promo Diskon Berakhir Sampai (Opsional)</label>
                    <input id="pf-promo-sampai" type="date" wire:model="promo_sampai" class="w-full text-xs font-mono rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />
                    @error('promo_sampai') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>
            </div>
        </flux:card>

        <!-- 3. Stok Etalase, Gudang & Batas Minimum -->
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading size="lg">3. Inventaris & Pengaturan Stok</flux:heading>
                <div class="text-sm font-medium">
                    Total Stok Fisik: <span class="font-mono tabular-nums font-bold text-emerald-700 dark:text-emerald-400">{{ $totalStokHitung }}</span> {{ $satuan }}
                </div>
            </div>
            <flux:separator />

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="pf-stok-etalase" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Stok Etalase (Pajangan) *</label>
                    <input id="pf-stok-etalase" type="number" min="0" wire:model.live.debounce.250ms="stok_etalase" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />
                    @error('stok_etalase') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="pf-stok-gudang" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Stok Gudang (Cadangan) *</label>
                    <input id="pf-stok-gudang" type="number" min="0" wire:model.live.debounce.250ms="stok_gudang" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />
                    @error('stok_gudang') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="pf-min-stok" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Batas Minimum Stok (Peringatan) *</label>
                    <input id="pf-min-stok" type="number" min="0" wire:model="min_stok" class="w-full text-sm font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />
                    <span class="text-xs text-zinc-600 dark:text-zinc-400">Sistem memberi peringatan jika total &le; batas ini.</span>
                    @error('min_stok') <span class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</span> @enderror
                </div>
            </div>
        </flux:card>

        <!-- Tombol Aksi Simpan -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <flux:button href="{{ route('admin.produk.index') }}" variant="ghost" wire:navigate>
                Batal
            </flux:button>
            @if(! $isEditing)
            <flux:button type="button" wire:click="saveAndAddAnother" variant="subtle" icon="document-plus">
                Simpan &amp; Tambah Serupa
            </flux:button>
            @endif
            <flux:button type="submit" variant="primary" icon="check">
                {{ $isEditing ? 'Simpan Perubahan' : 'Tambahkan Produk' }}
            </flux:button>
        </div>
    </form>
</div>