<div class="space-y-6">
    <!-- Header Halaman: Bersih & Profesional -->
    <div
        class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 pb-4 border-b border-zinc-200 dark:border-zinc-800">
        <div>
            <flux:heading size="xl" level="1">Profil Toko & Struk Kasir</flux:heading>
            <flux:subheading class="mt-0.5">
                Konfigurasi identitas gerai, kontak layanan, dan format cetak nota kasir thermal.
            </flux:subheading>
        </div>
    </div>

    <!-- Layout Grid: 7 Kolom Form Pengaturan | 5 Kolom Live Preview Struk Thermal -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

        <!-- FORM PENGATURAN PROFIL TOKO (lg:col-span-7) -->
        <form wire:submit="save" class="lg:col-span-7 space-y-4">

            <!-- Card: Logo & Nama Aplikasi -->
            <div
                class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-xs p-4 space-y-3">
                <div class="flex items-center gap-2 pb-2 border-b border-zinc-100 dark:border-zinc-800">
                    <flux:icon name="photo" class="size-4 text-zinc-600 dark:text-zinc-400" />
                    <h2 class="text-xs font-bold text-zinc-800 dark:text-zinc-200 uppercase tracking-wide">
                        Logo &amp; Nama Aplikasi
                    </h2>
                </div>

                @php $currentLogoUrl = \App\Models\StoreProfile::logoUrl(); @endphp
                <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                    <div
                        class="flex size-16 shrink-0 items-center justify-center rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 overflow-hidden">
                        @if($logo)
                            <img src="{{ $logo->temporaryUrl() }}" alt="Preview logo baru"
                                class="size-full object-contain" />
                        @elseif($currentLogoUrl)
                            <img src="{{ $currentLogoUrl }}" alt="Logo toko" class="size-full object-contain" />
                        @else
                            <flux:icon name="photo" class="size-6 text-zinc-400" />
                        @endif
                    </div>

                    <div class="flex-1 space-y-1.5">
                        <label for="pt-logo" class="block text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Upload Logo Baru (PNG, JPG, WebP, maks. 2 MB):
                        </label>
                        <input id="pt-logo" type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp"
                            class="block w-full text-xs text-zinc-600 dark:text-zinc-400 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-zinc-100 file:text-zinc-800 hover:file:bg-zinc-200 dark:file:bg-zinc-800 dark:file:text-zinc-200 dark:hover:file:bg-zinc-700" />
                        <div class="flex items-center gap-3">
                            <p class="text-[11px] text-zinc-600 dark:text-zinc-400">Tampil di sidebar dan halaman login.
                                Klik <strong>Simpan Profil Toko</strong> setelah memilih gambar.</p>
                            @if($currentLogoUrl || filled($currentLogoPath) || $logo)
                                <flux:button type="button" wire:click="removeLogo" variant="ghost" size="xs" icon="trash"
                                    class="text-rose-600 dark:text-rose-400 shrink-0">
                                    Hapus Logo
                                </flux:button>
                            @endif
                        </div>
                        @error('logo')
                            <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800 space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="pt-app-name" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Nama Aplikasi:
                        </label>
                        @if(filled($app_name))
                            <flux:button type="button" wire:click="clearAppName" variant="ghost" size="xs" icon="trash"
                                class="text-rose-600 dark:text-rose-400 shrink-0">
                                Hapus Nama
                            </flux:button>
                        @endif
                    </div>
                    <input id="pt-app-name" type="text" wire:model="app_name" maxlength="60"
                        placeholder="Kosongkan untuk menyembunyikan nama aplikasi"
                        class="w-full py-1.5 px-3 text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400 font-medium">
                    @error('app_name')
                        <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Card: Identitas Utama Toko -->
            <div
                class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-xs p-4 space-y-3">
                <div class="flex items-center gap-2 pb-2 border-b border-zinc-100 dark:border-zinc-800">
                    <flux:icon name="building-storefront" class="size-4 text-zinc-600 dark:text-zinc-400" />
                    <h2 class="text-xs font-bold text-zinc-800 dark:text-zinc-200 uppercase tracking-wide">
                        Informasi Utama Gerai
                    </h2>
                </div>

                <div class="space-y-3">
                    <div class="space-y-1">
                        <label for="pt-nama-toko" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Nama Toko / Minimarket: <span class="text-rose-500">*</span>
                        </label>
                        <input id="pt-nama-toko" type="text" wire:model.live.debounce.300ms="nama_toko"
                            placeholder="Contoh: MAPOS MINIMARKET"
                            class="w-full py-2 px-3 text-sm rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400 font-medium">
                        @error('nama_toko')
                            <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1">
                        <label for="pt-slogan" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Slogan / Deskripsi Baris Ke-2:
                        </label>
                        <input id="pt-slogan" type="text" wire:model.live.debounce.300ms="slogan"
                            placeholder="Contoh: Sistem Kasir & Manajemen POS"
                            class="w-full py-1.5 px-3 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400">
                        @error('slogan')
                            <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <label for="pt-telepon" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                                Nomor Telepon / WhatsApp:
                            </label>
                            <input id="pt-telepon" type="text" wire:model.live.debounce.300ms="telepon"
                                placeholder="Contoh: (085) 555-555-555"
                                class="w-full py-1.5 px-3 text-xs font-mono rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400">
                            @error('telepon')
                                <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-1">
                            <label for="pt-email" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                                Alamat Email:
                            </label>
                            <input id="pt-email" type="email" wire:model.live.debounce.300ms="email"
                                placeholder="Contoh: kasir@mapos.id"
                                class="w-full py-1.5 px-3 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400">
                            @error('email')
                                <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card: Alamat Lengkap Toko -->
            <div
                class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-xs p-4 space-y-3">
                <div class="flex items-center gap-2 pb-2 border-b border-zinc-100 dark:border-zinc-800">
                    <flux:icon name="map-pin" class="size-4 text-zinc-600 dark:text-zinc-400" />
                    <h2 class="text-xs font-bold text-zinc-800 dark:text-zinc-200 uppercase tracking-wide">
                        Alamat Fisik Toko
                    </h2>
                </div>

                <div class="space-y-1">
                    <label for="pt-alamat" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                        Alamat Lengkap (Tercetak di Struk):
                    </label>
                    <textarea id="pt-alamat" wire:model.live.debounce.300ms="alamat" rows="2"
                        placeholder="Contoh: Jl. Soedirman No. 10 - Telp: (085) 555-555-555"
                        class="w-full py-2 px-3 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400"></textarea>
                    @error('alamat')
                        <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Card: Konfigurasi Struk Thermal Kasir -->
            <div
                class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-xs p-4 space-y-3">
                <div class="flex items-center gap-2 pb-2 border-b border-zinc-100 dark:border-zinc-800">
                    <flux:icon name="printer" class="size-4 text-zinc-600 dark:text-zinc-400" />
                    <h2 class="text-xs font-bold text-zinc-800 dark:text-zinc-200 uppercase tracking-wide">
                        Format Struk Nota Kasir
                    </h2>
                </div>

                <div class="space-y-3">
                    <div class="space-y-1">
                        <label for="pt-footer" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Catatan Struk (Footer Nota):
                        </label>
                        <textarea id="pt-footer" wire:model.live.debounce.300ms="footer_struk" rows="2"
                            placeholder="Contoh: Barang yang sudah dibeli tidak dapat ditukar/dikembalikan. Terima kasih atas kunjungan Anda!"
                            class="w-full py-2 px-3 text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400"></textarea>
                        @error('footer_struk')
                            <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <span class="block text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Lebar Kertas Printer Struk:
                        </span>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label for="pt-paper-58"
                                class="flex items-center gap-2.5 p-3 rounded-lg border cursor-pointer transition {{ $ukuran_kertas === '58mm' ? 'bg-zinc-50 dark:bg-zinc-800/80 border-zinc-900 dark:border-zinc-100' : 'border-zinc-200 dark:border-zinc-700' }}">
                                <input id="pt-paper-58" type="radio" wire:model.live="ukuran_kertas" value="58mm"
                                    class="accent-emerald-700 text-emerald-700 focus:ring-emerald-600">
                                <div>
                                    <div class="text-xs font-bold text-zinc-900 dark:text-zinc-100 font-mono">58mm
                                        (Kecil)</div>
                                    <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Printer thermal
                                        portable/Bluetooth</div>
                                </div>
                            </label>

                            <label for="pt-paper-80"
                                class="flex items-center gap-2.5 p-3 rounded-lg border cursor-pointer transition {{ $ukuran_kertas === '80mm' ? 'bg-zinc-50 dark:bg-zinc-800/80 border-zinc-900 dark:border-zinc-100' : 'border-zinc-200 dark:border-zinc-700' }}">
                                <input id="pt-paper-80" type="radio" wire:model.live="ukuran_kertas" value="80mm"
                                    class="accent-emerald-700 text-emerald-700 focus:ring-emerald-600">
                                <div>
                                    <div class="text-xs font-bold text-zinc-900 dark:text-zinc-100 font-mono">80mm
                                        (Standar Kasir)</div>
                                    <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Printer kasir desktop
                                        USB/LAN</div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="space-y-1.5 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                        <label for="pt-escpos" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Nama Share Printer Thermal USB :
                        </label>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <input id="pt-escpos" type="text" wire:model.live.debounce.300ms="escpos_printer_name"
                                placeholder="Contoh: POS58 atau \\127.0.0.1\POS58"
                                class="flex-1 py-1.5 px-3 text-xs font-mono rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400">
                            @if(filled($escpos_printer_name))
                                <flux:button type="button" wire:click="testEscPosPrint" variant="subtle" size="sm"
                                    icon="printer" wire:loading.attr="disabled">
                                    Tes Cetak ESC/POS
                                </flux:button>
                            @endif
                        </div>
                        <p class="text-[11px] text-zinc-600 dark:text-zinc-400">Aktifkan <strong>Share this
                                printer</strong> pada pengaturan printer USB Windows, lalu ketik nama share-nya di sini.
                            Kosongkan jika hanya memakai Print Standard browser.</p>
                        @error('escpos_printer_name')
                            <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                        <label for="pt-max-refund" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                            Batas Maksimal Refund Kasir (Rp):
                        </label>
                        <input id="pt-max-refund" type="number" min="0" step="5000" wire:model="kasir_max_refund"
                            placeholder="50000"
                            class="w-full py-1.5 px-3 text-xs font-mono tabular-nums rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400">
                        <p class="text-[11px] text-zinc-600 dark:text-zinc-400">Kasir hanya dapat memproses retur
                            penjualan jika memiliki shift aktif dan total refund tidak melebihi nominal ini. Isi <span
                                class="font-mono font-bold">0</span> untuk menonaktifkan.</p>
                        @error('kasir_max_refund')
                            <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <!-- Card: QRIS Manual (Static-to-Dynamic) -->
            <div x-data="{
                    cropOpen: false,
                    decodeError: '',
                    decoding: false,
                    imgEl: null,
                    box: { x: 40, y: 40, size: 220 },
                    dragging: false,
                    dragOffset: { x: 0, y: 0 },
                    async handlePosterSelect(e) {
                        const file = e.target.files?.[0];
                        if (!file) return;
                        this.decodeError = '';
                        e.target.value = '';

                        if (typeof window.decodeQrisImageFile === 'function') {
                            try {
                                const direct = await window.decodeQrisImageFile(file);
                                if (direct) {
                                    $wire.set('qris_static_payload', direct);
                                    return;
                                }
                            } catch {
                                // Fall back to cropper modal for noisy posters
                            }
                        }

                        const reader = new FileReader();
                        reader.onload = () => {
                            const img = new Image();
                            img.onload = () => {
                                this.imgEl = img;
                                this.cropOpen = true;
                                this.$nextTick(() => this.initCanvas());
                            };
                            img.src = reader.result;
                        };
                        reader.readAsDataURL(file);
                    },
                    initCanvas() {
                        const c = this.$refs.cropCanvas;
                        if (!c || !this.imgEl) return;
                        const maxW = 360;
                        const maxH = 380;
                        const scale = Math.min(1, maxW / this.imgEl.width, maxH / this.imgEl.height);
                        c.width = Math.round(this.imgEl.width * scale);
                        c.height = Math.round(this.imgEl.height * scale);
                        const s = Math.round(Math.min(c.width, c.height) * 0.65);
                        this.box = {
                            x: Math.round((c.width - s) / 2),
                            y: Math.round((c.height - s) / 2),
                            size: s,
                        };
                        this.draw();
                    },
                    draw() {
                        const c = this.$refs.cropCanvas;
                        if (!c || !this.imgEl) return;
                        const ctx = c.getContext('2d');
                        ctx.clearRect(0, 0, c.width, c.height);
                        ctx.drawImage(this.imgEl, 0, 0, c.width, c.height);
                        ctx.fillStyle = 'rgba(0,0,0,0.45)';
                        ctx.fillRect(0, 0, c.width, c.height);
                        ctx.save();
                        ctx.beginPath();
                        ctx.rect(this.box.x, this.box.y, this.box.size, this.box.size);
                        ctx.clip();
                        ctx.drawImage(this.imgEl, 0, 0, c.width, c.height);
                        ctx.restore();
                        ctx.strokeStyle = '#10b981';
                        ctx.lineWidth = 2;
                        ctx.strokeRect(this.box.x, this.box.y, this.box.size, this.box.size);
                    },
                    canvasCoords(e) {
                        const c = this.$refs.cropCanvas;
                        const rect = c.getBoundingClientRect();
                        return {
                            px: (e.clientX - rect.left) * (c.width / rect.width),
                            py: (e.clientY - rect.top) * (c.height / rect.height),
                        };
                    },
                    startDrag(e) {
                        const { px, py } = this.canvasCoords(e);
                        this.dragging = true;
                        this.dragOffset = { x: px - this.box.x, y: py - this.box.y };
                    },
                    onDrag(e) {
                        if (!this.dragging) return;
                        const c = this.$refs.cropCanvas;
                        const { px, py } = this.canvasCoords(e);
                        const nx = Math.max(0, Math.min(c.width - this.box.size, px - this.dragOffset.x));
                        const ny = Math.max(0, Math.min(c.height - this.box.size, py - this.dragOffset.y));
                        this.box.x = Math.round(nx);
                        this.box.y = Math.round(ny);
                        this.draw();
                    },
                    stopDrag() { this.dragging = false; },
                    resizeCrop(delta) {
                        const c = this.$refs.cropCanvas;
                        if (!c) return;
                        const maxS = Math.min(c.width, c.height);
                        const ns = Math.max(80, Math.min(maxS, this.box.size + delta));
                        this.box.size = ns;
                        this.box.x = Math.min(this.box.x, c.width - ns);
                        this.box.y = Math.min(this.box.y, c.height - ns);
                        this.draw();
                    },
                    async decodeCropped() {
                        const c = this.$refs.cropCanvas;
                        if (!c || !this.imgEl || typeof window.decodeQrisImageFile !== 'function') {
                            this.decodeError = 'Decoder QR belum siap. Silakan muat ulang halaman atau tempel payload manual.';
                            return;
                        }
                        this.decoding = true;
                        this.decodeError = '';
                        try {
                            const scaleX = this.imgEl.width / c.width;
                            const scaleY = this.imgEl.height / c.height;
                            const srcW = Math.round(this.box.size * scaleX);
                            const srcH = Math.round(this.box.size * scaleY);
                            const pad = Math.max(24, Math.round(Math.max(srcW, srcH) * 0.08));
                            const out = document.createElement('canvas');
                            out.width = srcW + (pad * 2);
                            out.height = srcH + (pad * 2);
                            const outCtx = out.getContext('2d');
                            outCtx.fillStyle = '#ffffff';
                            outCtx.fillRect(0, 0, out.width, out.height);
                            outCtx.drawImage(
                                this.imgEl,
                                this.box.x * scaleX, this.box.y * scaleY, srcW, srcH,
                                pad, pad, srcW, srcH
                            );
                            const blob = await new Promise((res) => out.toBlob(res, 'image/png'));
                            const file = new File([blob], 'qris-crop.png', { type: 'image/png' });
                            const decoded = await window.decodeQrisImageFile(file);
                            $wire.set('qris_static_payload', decoded);
                            this.cropOpen = false;
                        } catch (err) {
                            this.decodeError = 'QR tidak terbaca dari area crop. Coba perbesar/geser kotak ke area kotak QR saja, atau tempel teks payload secara manual.';
                        } finally {
                            this.decoding = false;
                        }
                    }
                }"
                class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 shadow-xs p-4 space-y-3">
                <div class="flex items-center justify-between pb-2 border-b border-zinc-100 dark:border-zinc-800">
                    <div class="flex items-center gap-2">
                        <flux:icon name="qr-code" class="size-4 text-zinc-600 dark:text-zinc-400" />
                        <h2 class="text-xs font-bold text-zinc-800 dark:text-zinc-200 uppercase tracking-wide">
                            QRIS Toko
                        </h2>
                    </div>
                    <label
                        class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                        <input type="checkbox" wire:model.live="qris_enabled"
                            class="rounded border-zinc-300 dark:border-zinc-600 accent-emerald-700 text-emerald-700 focus:ring-emerald-600" />
                        <span>Aktifkan</span>
                    </label>
                </div>

                <div class="space-y-3 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <label
                            class="flex items-start gap-2 p-2.5 rounded-lg border cursor-pointer {{ $qris_mode === 'manual_dynamic' ? 'bg-zinc-50 dark:bg-zinc-800/80 border-zinc-900 dark:border-zinc-100' : 'border-zinc-200 dark:border-zinc-700' }}">
                            <input type="radio" wire:model.live="qris_mode" value="manual_dynamic"
                                class="mt-0.5 accent-emerald-700" />
                            <div>
                                <div class="font-bold text-zinc-900 dark:text-zinc-100">Dinamis (Nominal Otomatis)</div>
                                <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Nominal belanja otomatis
                                    terisi saat pelanggan scan.</div>
                            </div>
                        </label>
                        <label
                            class="flex items-start gap-2 p-2.5 rounded-lg border cursor-pointer {{ $qris_mode === 'manual_static' ? 'bg-zinc-50 dark:bg-zinc-800/80 border-zinc-900 dark:border-zinc-100' : 'border-zinc-200 dark:border-zinc-700' }}">
                            <input type="radio" wire:model.live="qris_mode" value="manual_static"
                                class="mt-0.5 accent-emerald-700" />
                            <div>
                                <div class="font-bold text-zinc-900 dark:text-zinc-100">Statis (Fallback)</div>
                                <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Tampilkan QRIS asli toko;
                                    pelanggan input nominal manual.</div>
                            </div>
                        </label>
                    </div>

                    <div class="space-y-1.5">
                        <label class="block font-semibold text-zinc-700 dark:text-zinc-300">
                            Scan dari Gambar Poster QRIS Toko (PNG/JPG):
                        </label>
                        <input type="file" accept="image/png,image/jpeg,image/webp" @change="handlePosterSelect($event)"
                            class="block w-full text-xs text-zinc-600 dark:text-zinc-400 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-zinc-100 file:text-zinc-800 hover:file:bg-zinc-200 dark:file:bg-zinc-800 dark:file:text-zinc-200 dark:hover:file:bg-zinc-700" />
                    </div>

                    <div class="space-y-1">
                        <label for="pt-qris-payload" class="block font-semibold text-zinc-700 dark:text-zinc-300">
                            String Payload QRIS Statis (atau tempel manual):
                        </label>
                        <textarea id="pt-qris-payload" wire:model.live.debounce.400ms="qris_static_payload" rows="2"
                            placeholder="00020101021126..."
                            class="w-full py-1.5 px-2.5 text-[11px] font-mono rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100"></textarea>
                        @error('qris_static_payload')
                            <p class="text-xs text-rose-600 dark:text-rose-400 font-mono">{{ $message }}</p>
                        @enderror
                    </div>

                    @if($qris_merchant_name !== '' && $qrisValidationError === '')
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300">
                            <div class="text-[11px] font-medium">
                                Valid QRIS — Terdeteksi: <strong>{{ $qris_merchant_name }}</strong>@if($qris_merchant_city)
                                ({{ $qris_merchant_city }})@endif
                            </div>
                            <flux:button type="button" wire:click="openQrisTestModal" variant="subtle" size="xs"
                                icon="qr-code">
                                Test Generate QR (Rp100)
                            </flux:button>
                        </div>
                    @elseif($qrisValidationError !== '')
                        <div
                            class="p-2 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-[11px]">
                            {{ $qrisValidationError }}
                        </div>
                    @endif
                </div>

                <!-- Modal Cropper Gambar QRIS -->
                <div x-show="cropOpen" x-cloak
                    class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
                    <div
                        class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 p-4 max-w-md w-full space-y-3 shadow-xl">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-zinc-900 dark:text-zinc-100">Potong Area Kotak QRIS</h3>
                            <button type="button" @click="cropOpen = false"
                                class="text-xs text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">Tutup</button>
                        </div>
                        <p class="text-[11px] text-zinc-600 dark:text-zinc-400">Geser kotak hijau tepat ke bagian QR
                            hitam-putih saja (abaikan logo/teks poster).</p>
                        <div class="flex justify-center">
                            <canvas x-ref="cropCanvas" @mousedown="startDrag($event)" @mousemove="onDrag($event)"
                                @mouseup="stopDrag()" @mouseleave="stopDrag()"
                                class="rounded border border-zinc-300 dark:border-zinc-700 cursor-move max-w-full"></canvas>
                        </div>
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="resizeCrop(-25)"
                                    class="px-2 py-1 rounded border border-zinc-300 dark:border-zinc-700">-
                                    Kecilkan</button>
                                <button type="button" @click="resizeCrop(25)"
                                    class="px-2 py-1 rounded border border-zinc-300 dark:border-zinc-700">+
                                    Besarkan</button>
                            </div>
                            <button type="button" @click="decodeCropped()" :disabled="decoding"
                                class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-semibold disabled:opacity-50">
                                <span x-show="!decoding">Baca QRIS</span>
                                <span x-show="decoding">Membaca...</span>
                            </button>
                        </div>
                        <p x-show="decodeError" x-text="decodeError"
                            class="text-[11px] text-rose-600 dark:text-rose-400"></p>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled">
                    <span wire:loading.remove>Simpan Profil Toko</span>
                    <span wire:loading>Menyimpan...</span>
                </flux:button>
            </div>
        </form>

        <!-- PRATINJAU STRUK THERMAL REAL-TIME (lg:col-span-5) -->
        <div class="lg:col-span-5 space-y-3">
            <div class="flex items-center justify-between pb-1">
                <div
                    class="flex items-center gap-1.5 text-xs font-bold text-zinc-700 dark:text-zinc-300 uppercase tracking-wide">
                    <flux:icon name="eye" class="size-4 text-zinc-600 dark:text-zinc-400" />
                    <span>Pratinjau Struk Kasir</span>
                </div>
                <span
                    class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400 border border-zinc-200 dark:border-zinc-700">
                    KERTAS {{ strtoupper($ukuran_kertas) }}
                </span>
            </div>

            <!-- Slip Struk Thermal Kertas -->
            <div
                class="bg-white text-zinc-900 border border-dashed border-zinc-300 dark:border-zinc-600 rounded p-4 font-mono text-xs leading-relaxed space-y-2 shadow-sm {{ $ukuran_kertas === '80mm' ? 'max-w-[360px]' : 'max-w-[300px]' }} mx-auto">
                <!-- Header Toko -->
                <div class="text-center space-y-0.5 pb-2 border-b border-dashed border-zinc-400">
                    <div class="text-sm font-bold tracking-wider uppercase">
                        {{ filled($nama_toko) ? $nama_toko : 'NAMA TOKO ANDA' }}
                    </div>
                    @if(filled($slogan))
                        <div class="text-[10px] text-zinc-600">
                            {{ $slogan }}
                        </div>
                    @endif
                    <div class="text-[10px] text-zinc-500">
                        {{ filled($alamat) ? $alamat : 'Alamat gerai toko Anda' }}
                    </div>
                    @if(filled($telepon))
                        <div class="text-[10px] text-zinc-500">
                            Telp: {{ $telepon }}
                        </div>
                    @endif
                </div>

                <!-- Info Sample Transaksi -->
                <div class="text-[10px] space-y-0.5 pb-1 border-b border-dashed border-zinc-300 text-zinc-600">
                    <div class="flex justify-between">
                        <span>No: TRX-CONTOH-0001</span>
                        <span>Kasir: {{ auth()->user()->name }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>{{ now()->format('d/m/Y H:i') }}</span>
                        <span>Tunai</span>
                    </div>
                </div>

                <!-- Daftar Sample Item Belanja -->
                <div class="space-y-1 py-1 border-b border-dashed border-zinc-300 text-xs">
                    <div>
                        <div class="font-semibold text-zinc-800">Minyak Goreng 1L</div>
                        <div class="flex justify-between text-[11px] text-zinc-600">
                            <span>1 x 18.000</span>
                            <span class="font-bold text-zinc-900">Rp 18.000</span>
                        </div>
                    </div>
                    <div>
                        <div class="font-semibold text-zinc-800">Gula Pasir 1kg</div>
                        <div class="flex justify-between text-[11px] text-zinc-600">
                            <span>2 x 15.000</span>
                            <span class="font-bold text-zinc-900">Rp 30.000</span>
                        </div>
                    </div>
                </div>

                <!-- Rincian Sample Total -->
                <div class="space-y-0.5 pt-1 pb-1.5 border-b border-dashed border-zinc-400 text-xs">
                    <div class="flex justify-between font-bold">
                        <span>TOTAL</span>
                        <span>Rp 48.000</span>
                    </div>
                    <div class="flex justify-between text-[11px]">
                        <span>Bayar Tunai</span>
                        <span>Rp 50.000</span>
                    </div>
                    <div class="flex justify-between font-bold text-[11px]">
                        <span>Kembali</span>
                        <span>Rp 2.000</span>
                    </div>
                </div>

                <!-- Footer Struk Custom Toko -->
                <div class="text-center text-[10px] text-zinc-500 pt-1.5 space-y-0.5">
                    <div>*** TERIMA KASIH ATAS KUNJUNGAN ANDA ***</div>
                    @if(filled($footer_struk))
                        <div class="italic text-[9px] text-zinc-600">
                            {{ $footer_struk }}
                        </div>
                    @endif
                </div>
            </div>

            <div
                class="text-[11px] text-zinc-500 dark:text-zinc-400 p-2.5 rounded bg-zinc-50 dark:bg-zinc-800/40 border border-zinc-200 dark:border-zinc-800 leading-relaxed font-mono">
                <span class="font-bold text-zinc-700 dark:text-zinc-300">[i] Informasi:</span>
                Perubahan pada halaman ini otomatis tersimpan ke sistem dan diterapkan pada seluruh cetakan struk kasir
                dan dokumen rekap laporan.
            </div>
        </div>

    </div>

    <!-- Modal Test QRIS Rp100 -->
    <flux:modal wire:model="showQrisTestModal" class="md:w-[360px] space-y-3">
        <div>
            <flux:heading size="lg">Test QRIS ({{ $qris_mode === 'manual_dynamic' ? 'Dinamis Rp100' : 'Statis' }})
            </flux:heading>
            <flux:subheading>{{ $qris_merchant_name }} {{ $qris_merchant_city ? '(' . $qris_merchant_city . ')' : '' }}
            </flux:subheading>
        </div>

        <div wire:key="qris-test-{{ md5($qrisTestPayload) }}" x-data="{ payload: @js($qrisTestPayload) }"
            x-init="$nextTick(() => { if (payload && typeof window.renderQrisQr === 'function') window.renderQrisQr($refs.qrBox, payload); })"
            x-on:render-qris-test.window="payload = $event.detail.payload; $nextTick(() => { if (payload && typeof window.renderQrisQr === 'function') window.renderQrisQr($refs.qrBox, payload); })"
            class="p-3 bg-white rounded-lg border border-zinc-200 flex justify-center">
            <div x-ref="qrBox" class="min-h-[176px] flex items-center justify-center text-xs text-zinc-500">Memuat QR...
            </div>
        </div>

        <p class="text-[11px] text-zinc-600 dark:text-zinc-400 text-center">
            Scan dengan m-Banking / GoPay / DANA untuk memastikan nama merchant & nominal Rp100 terbaca benar tanpa
            prompt tip.
        </p>

        <div class="flex justify-end">
            <flux:button type="button" wire:click="$set('showQrisTestModal', false)" variant="subtle" size="sm">Tutup
            </flux:button>
        </div>
    </flux:modal>
</div>