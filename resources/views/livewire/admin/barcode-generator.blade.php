<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-zinc-200 dark:border-zinc-800">
        <div>
            <div class="flex items-center gap-2">
                <flux:heading size="xl" level="1">Generator & Validasi Barcode</flux:heading>
            </div>
            <flux:subheading>Buat kode barcode barang dan periksa apakah kode siap dipindai sebelum dicetak.</flux:subheading>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Kolom Kiri: Form Input & Generator -->
        <div class="md:col-span-1 space-y-6">
            <!-- 1. Input / Scan Barcode -->
            <flux:card class="space-y-4">
                <flux:heading size="lg">Masukkan atau Pindai Kode</flux:heading>
                <flux:separator />

                <!-- Input Langsung / Scan -->
                <div>
                    <label for="bg-barcode" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Ketik / Scan Barcode</label>
                    <input
                        id="bg-barcode"
                        type="text"
                        wire:model.live.debounce.300ms="barcode"
                        placeholder="Scan atau ketik kode..."
                        class="w-full font-mono text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100" />
                </div>

                <!-- Atau Pilih Produk -->
                <div>
                    <label for="bg-product" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Atau Pilih dari Produk</label>
                    <select id="bg-product" wire:model.live="selectedProductId" class="w-full text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100">
                        <option value="">-- Pilih Produk Terdaftar --</option>
                        @foreach($products as $p)
                        <option value="{{ $p->id }}">{{ $p->kode_produk }} - {{ $p->nama }}</option>
                        @endforeach
                    </select>
                </div>
            </flux:card>

            <!-- 2. Pembuat Kode Internal -->
            <flux:card class="space-y-4 bg-zinc-50 dark:bg-zinc-800/40">
                <div>
                    <flux:heading size="md">Buat Barcode Otomatis</flux:heading>
                    <flux:text size="xs" class="text-zinc-600 dark:text-zinc-400">Format kode otomatis toko berdasarkan kategori barang yang dipilih.</flux:text>
                </div>
                <flux:separator />

                <div>
                    <label for="bg-golongan" class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Pilih Golongan</label>
                    <select id="bg-golongan" wire:model="selectedGolonganId" class="w-full text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100">
                        @foreach($golongans as $g)
                        <option value="{{ $g->id }}">{{ $g->kode_golongan }} - {{ $g->nama_golongan }}</option>
                        @endforeach
                    </select>
                </div>

                <flux:button type="button" wire:click="generateInternal" variant="primary" class="w-full" icon="qr-code">
                    Buat Kode Otomatis
                </flux:button>
            </flux:card>
        </div>

        <div class="md:col-span-2 space-y-6">
            <!-- Kartu Visual Barcode -->
            <flux:card class="p-6 text-center space-y-6 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700">
                <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800 pb-3">
                    <div class="flex items-center gap-2">
                        <flux:icon name="qr-code" class="size-5 text-emerald-700 dark:text-emerald-400" />
                        <span class="text-sm font-semibold">Pratinjau Barcode</span>
                    </div>
                    <span class="text-xs font-mono text-zinc-600 dark:text-zinc-400">
                        Format: {{ $detectedType }}
                    </span>
                </div>

                <!-- Preview Area (Background Putih untuk Kontras Barcode) -->
                <div class="p-6 bg-white rounded-xl shadow-xs border border-zinc-200 inline-block mx-auto max-w-full overflow-x-auto text-black">
                    @if($barcodeSvg)
                    <div class="flex justify-center barcode-svg-container">
                        {!! $barcodeSvg !!}
                    </div>
                    <div class="mt-2 text-base font-mono font-bold tracking-widest text-zinc-900">
                        {{ chunk_split($barcode, 4, ' ') }}
                    </div>
                    @else
                    <div class="py-10 px-8 text-zinc-600 text-sm">
                        Barcode belum tersedia atau format kode tidak valid.
                    </div>
                    @endif
                </div>

                <!-- Status Validasi -->
                <div class="flex items-center justify-center gap-2 p-3 rounded-lg text-sm text-center {{ $validationStatus === 'success' ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300' : ($validationStatus === 'warning' ? 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300') }}">
                    @if($validationStatus === 'success')
                        <flux:icon name="check-circle" class="size-4 shrink-0 text-emerald-700 dark:text-emerald-400" />
                    @elseif($validationStatus === 'warning')
                        <flux:icon name="exclamation-triangle" class="size-4 shrink-0 text-amber-700 dark:text-amber-400" />
                    @else
                        <flux:icon name="information-circle" class="size-4 shrink-0 text-zinc-500 dark:text-zinc-400" />
                    @endif
                    <span>{{ $validationMessage }}</span>
                </div>

                <!-- Metadata Teknis Barcode -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-left pt-2 border-t border-zinc-100 dark:border-zinc-800 text-xs">
                    <div>
                        <span class="text-zinc-600 dark:text-zinc-400 block">Panjang Karakter:</span>
                        <span class="font-mono font-semibold">{{ strlen($barcode) }} Digit</span>
                    </div>
                    <div>
                        <span class="text-zinc-600 dark:text-zinc-400 block">Pemeriksaan Kode:</span>
                        <span class="font-mono font-semibold">
                            @if(strlen($barcode) === 13 && ctype_digit($barcode))
                            Digit terakhir: {{ substr($barcode, -1) }} ({{ $isValidEan13 ? 'Sesuai' : 'Tidak Cocok' }})
                            @else
                            Format {{ $detectedType }}
                            @endif
                        </span>
                    </div>
                    <div>
                        <span class="text-zinc-600 dark:text-zinc-400 block">Alat Pemindai:</span>
                        @if(!$barcodeSvg)
                            <span class="font-semibold text-zinc-500 dark:text-zinc-400">Belum Siap</span>
                        @elseif($validationStatus === 'warning')
                            <span class="font-semibold text-amber-600 dark:text-amber-400">Perlu Perbaikan</span>
                        @else
                            <span class="font-semibold text-emerald-700 dark:text-emerald-400">Siap Dipindai</span>
                        @endif
                    </div>
                </div>

                <!-- Tombol Aksi Langsung (Action Bridge) -->
                @if($barcodeSvg)
                <div class="pt-4 border-t border-zinc-100 dark:border-zinc-800 flex flex-wrap items-center justify-center gap-2.5">
                    @if($existingProduct)
                        <flux:button
                            href="{{ route('admin.barcode.print-label', ['product_id' => $existingProduct->id]) }}"
                            variant="primary"
                            size="sm"
                            icon="printer"
                            wire:navigate>
                            Cetak Label Barcode
                        </flux:button>
                        <flux:button
                            href="{{ route('admin.produk.edit', $existingProduct->id) }}"
                            variant="filled"
                            size="sm"
                            icon="pencil-square"
                            wire:navigate>
                            Edit Produk: {{ \Illuminate\Support\Str::limit($existingProduct->nama, 20) }}
                        </flux:button>
                    @else
                        <flux:button
                            href="{{ route('admin.barcode.print-label', ['code' => $barcode]) }}"
                            variant="primary"
                            size="sm"
                            icon="printer"
                            wire:navigate>
                            Cetak Label Barcode
                        </flux:button>
                        <flux:button
                            href="{{ route('admin.produk.create', ['barcode' => $barcode]) }}"
                            variant="filled"
                            size="sm"
                            icon="plus"
                            wire:navigate>
                            Daftarkan Produk Baru
                        </flux:button>
                    @endif

                    <div
                        data-code="{{ $barcode }}"
                        x-data="{
                        copied: false,
                        async copyCode() {
                            const text = this.$root?.dataset?.code || this.$wire?.barcode || '';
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
                            this.copied = true;
                            setTimeout(() => { this.copied = false; }, 2000);
                        }
                    }">
                        <flux:button 
                            type="button" 
                            variant="subtle" 
                            size="sm" 
                            icon="clipboard-document"
                            @click="copyCode()">
                            <span x-show="!copied">Salin Kode</span>
                            <span x-show="copied" x-cloak class="text-emerald-600 dark:text-emerald-400 font-semibold">Tersalin!</span>
                        </flux:button>
                    </div>
                </div>
                @endif
            </flux:card>

            <!-- Card Panduan Format Barcode -->
            <flux:card class="space-y-3 bg-zinc-50 dark:bg-zinc-800/30 text-xs text-zinc-600 dark:text-zinc-400">
                <flux:heading size="sm" class="text-zinc-700 dark:text-zinc-300">Panduan Format Barcode:</flux:heading>
                <ul class="list-disc list-inside space-y-1">
                    <li><strong>EAN-13 (13 Angka)</strong>: Format umum barang toko maupun kode barcode otomatis dari sistem.</li>
                    <li><strong>UPC-A (12 Angka)</strong>: Format kemasan barang impor; sistem otomatis menyesuaikan jika angka awal berbeda.</li>
                    <li><strong>EAN-8 (8 Angka)</strong>: Digunakan untuk kemasan barang berukuran kecil.</li>
                    <li><strong>Code 128</strong>: Format bebas untuk kode huruf dan angka atau kode pendek khusus toko.</li>
                </ul>
            </flux:card>
        </div>
    </div>
</div>