<div class="space-y-6">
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

            #kasir-receipt-print-area,
            #kasir-receipt-print-area * {
                visibility: visible !important;
            }

            #kasir-receipt-print-area {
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

    <!-- Header Kasir -->
    <div class="no-print flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-zinc-200 dark:border-zinc-800">
        <div>
            <flux:heading size="xl" level="1">Riwayat Transaksi Saya</flux:heading>
            <flux:subheading class="mt-0.5">Daftar nota transaksi penjualan pada shift Anda dan cetak ulang struk pelanggan.</flux:subheading>
        </div>
        <div class="flex items-center gap-2">
            <flux:button href="{{ route('kasir.pos') }}" variant="primary" size="sm" icon="shopping-cart" class="bg-emerald-700 hover:bg-emerald-800 text-white" wire:navigate>
                Layar Kasir
            </flux:button>
        </div>
    </div>

    <!-- Ringkasan Shift Kasir (High-Density, Solid Neutral) -->
    <div class="no-print grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                <span>Total Uang Penjualan (Shift)</span>
                <flux:icon name="banknotes" class="size-4 text-emerald-700 dark:text-emerald-400" />
            </div>
            <div class="text-2xl font-black font-mono tabular-nums text-zinc-900 dark:text-zinc-100">
                Rp {{ number_format($totalOmzet, 0, ',', '.') }}
            </div>
            <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Total penerimaan kasir pada tanggal terpilih</div>
        </div>

        <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                <span>Total Pelanggan Dilayani</span>
                <flux:icon name="receipt-percent" class="size-4 text-zinc-500 dark:text-zinc-400" />
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums text-zinc-900 dark:text-zinc-100">
                {{ number_format($totalTransaksi) }} Nota
            </div>
            <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Jumlah transaksi selesai</div>
        </div>
    </div>

    <!-- Filter Tanggal (Compact) -->
    <div class="no-print p-3 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <label for="riwayat-filter-date" class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Pilih Tanggal Transaksi:</label>
            <input
                id="riwayat-filter-date"
                type="date"
                wire:model.live="filterDate"
                class="text-xs font-mono rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-1.5 text-zinc-900 dark:text-zinc-100" />
        </div>
        <flux:button type="button" wire:click="setToday" size="xs" variant="subtle">
            Hari Ini
        </flux:button>
    </div>

    <!-- Tabel Daftar Penjualan Kasir (High-Density) -->
    <div class="no-print rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs whitespace-nowrap">
                <thead class="bg-zinc-50 dark:bg-zinc-800/60 text-zinc-600 dark:text-zinc-400 uppercase text-[11px] font-semibold border-b border-zinc-200 dark:border-zinc-800">
                    <tr>
                        <th class="py-2.5 px-3">No. Transaksi</th>
                        <th class="py-2.5 px-3">Waktu</th>
                        <th class="py-2.5 px-3 text-center">Item</th>
                        <th class="py-2.5 px-3 text-right">Total Belanja</th>
                        <th class="py-2.5 px-3 text-right">Tunai / Bayar</th>
                        <th class="py-2.5 px-3 text-right">Kembalian</th>
                        <th class="py-2.5 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse($sales as $s)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/40 transition">
                        <td class="py-2 px-3 font-mono font-bold text-zinc-900 dark:text-zinc-100">
                            <div>{{ $s->no_transaksi }}</div>
                        </td>
                        <td class="py-2 px-3 font-mono text-[11px] text-zinc-600 dark:text-zinc-400">
                            {{ $s->waktu->format('H:i:s') }}
                        </td>
                        <td class="py-2 px-3 text-center font-mono tabular-nums text-zinc-600 dark:text-zinc-400">
                            {{ $s->items->sum('qty') }} item
                        </td>
                        <td class="py-2 px-3 text-right font-mono tabular-nums font-bold text-zinc-900 dark:text-zinc-100">
                            <div>Rp {{ number_format($s->total, 0, ',', '.') }}</div>
                            <div class="text-[10px] font-normal {{ $s->status_pembayaran === 'piutang' ? 'text-amber-700 dark:text-amber-400 font-bold' : 'text-zinc-600 dark:text-zinc-400' }}">
                                {{ strtoupper($s->metode_pembayaran ?? 'cash') }}{{ $s->status_pembayaran === 'piutang' ? ' (BON)' : '' }}
                            </div>
                        </td>
                        <td class="py-2 px-3 text-right font-mono tabular-nums text-zinc-600 dark:text-zinc-400">
                            Rp {{ number_format($s->bayar, 0, ',', '.') }}
                        </td>
                        <td class="py-2 px-3 text-right font-mono tabular-nums text-zinc-700 dark:text-zinc-300">
                            Rp {{ number_format($s->kembali, 0, ',', '.') }}
                        </td>
                        <td class="py-2 px-3 text-right">
                            <flux:button
                                type="button"
                                wire:click="showReceipt('{{ $s->id }}')"
                                size="xs"
                                variant="subtle"
                                icon="printer">
                                Cetak Struk
                            </flux:button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-6 text-center text-xs text-zinc-600 dark:text-zinc-400">
                            Belum ada transaksi penjualan pada tanggal terpilih.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($sales->hasPages())
        <div class="p-3 border-t border-zinc-200 dark:border-zinc-800">
            {{ $sales->links() }}
        </div>
        @endif
    </div>

    <!-- MODAL CETAK STRUK PEMBAYARAN KASIR -->
    <flux:modal wire:model="showReceiptModal" class="md:w-[440px] space-y-4">
        <div class="no-print">
            <div class="flex items-center gap-2">
                <flux:icon name="printer" class="size-5 text-emerald-600 dark:text-emerald-400" />
                <flux:heading size="lg">Cetak Ulang Struk Kasir</flux:heading>
            </div>
            <flux:subheading>Pratinjau struk transaksi untuk pelanggan.</flux:subheading>
        </div>

        @if($selectedSale)
        @php $storeProfile = \App\Models\StoreProfile::getProfile(); @endphp
        <!-- Area Cetak Struk (Thermal 80mm/58mm) -->
        <div id="kasir-receipt-print-area" class="p-4 bg-white text-zinc-900 border border-dashed border-zinc-300 rounded shadow-inner font-mono text-xs leading-relaxed space-y-2">
            <!-- Header Toko -->
            <div class="text-center space-y-0.5 pb-2 border-b border-dashed border-zinc-400">
                <div class="text-base font-bold tracking-wider">{{ $storeProfile->nama_toko }}</div>
                <div class="text-[10px] text-zinc-600 font-bold">*** SALINAN STRUK ***</div>
                @if($storeProfile->slogan)
                <div class="text-[10px] text-zinc-600">{{ $storeProfile->slogan }}</div>
                @endif
                <div class="text-[10px] text-zinc-500">{{ $storeProfile->alamat }} {{ filled($storeProfile->telepon) ? '- Telp: '.$storeProfile->telepon : '' }}</div>
            </div>

            <!-- Info Transaksi -->
            <div class="text-[11px] space-y-0.5 pb-1 border-b border-dashed border-zinc-300">
                <div class="flex justify-between">
                    <span>No. Transaksi:</span>
                    <span class="font-bold">{{ $selectedSale->no_transaksi }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Waktu:</span>
                    <span>{{ $selectedSale->waktu->format('d/m/Y H:i:s') }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Kasir:</span>
                    <span>{{ $selectedSale->nama_kasir_struk }}</span>
                </div>
                @if($selectedSale->customer)
                <div class="flex justify-between">
                    <span>Member:</span>
                    <span>{{ $selectedSale->customer->nama }}</span>
                </div>
                @endif
            </div>

            <!-- Daftar Item Belanja -->
            <div class="space-y-1.5 py-1 border-b border-dashed border-zinc-300">
                @foreach($selectedSale->items as $item)
                <div>
                    <div class="font-semibold">{{ $item->nama_produk }}</div>
                    <div class="flex justify-between text-[11px] text-zinc-600">
                        <span>{{ $item->qty }} x {{ number_format($item->harga_satuan, 0, ',', '.') }}</span>
                        <span class="font-bold text-zinc-900">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                    </div>
                </div>
                @endforeach
            </div>

            <!-- Rincian Total, Bayar & Kembali -->
            <div class="space-y-1 pt-1 pb-2 border-b border-dashed border-zinc-400 text-xs">
                <div class="flex justify-between text-[11px] text-zinc-600">
                    <span>Total Barang / Jumlah:</span>
                    <span>{{ $selectedSale->items->count() }} jenis ({{ $selectedSale->items->sum('qty') }} pcs)</span>
                </div>
                @if($selectedSale->potongan_poin > 0)
                <div class="flex justify-between text-[11px]">
                    <span>Tukar Poin ({{ $selectedSale->poin_dipakai }} poin)</span>
                    <span>- Rp {{ number_format($selectedSale->potongan_poin, 0, ',', '.') }}</span>
                </div>
                @endif
                <div class="flex justify-between font-bold text-sm">
                    <span>TOTAL</span>
                    <span>Rp {{ number_format($selectedSale->total, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Bayar ({{ strtoupper($selectedSale->metode_pembayaran ?? 'cash') }})</span>
                    <span>Rp {{ number_format($selectedSale->bayar, 0, ',', '.') }}</span>
                </div>
                @if($selectedSale->status_pembayaran === 'piutang')
                <div class="flex justify-between font-bold">
                    <span>Sisa Bon / Piutang</span>
                    <span>Rp {{ number_format($selectedSale->sisa_piutang, 0, ',', '.') }}</span>
                </div>
                @else
                <div class="flex justify-between font-bold">
                    <span>Kembali</span>
                    <span>Rp {{ number_format($selectedSale->kembali, 0, ',', '.') }}</span>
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
        @php $defaultPaper = ($storeProfile ?? \App\Models\StoreProfile::getProfile())->ukuran_kertas ?? '80mm'; @endphp
        <div class="no-print space-y-3 pt-2 border-t border-zinc-200 dark:border-zinc-800">
            <div class="flex items-center justify-between text-xs text-zinc-600 dark:text-zinc-400">
                <label for="kasir-paper-size" class="font-medium">Ukuran Kertas:</label>
                <select id="kasir-paper-size" class="text-xs bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 rounded-lg px-2.5 py-1.5 font-medium text-zinc-900 dark:text-zinc-100 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-emerald-600 dark:focus-visible:ring-emerald-400">
                    <option value="80mm" @selected($defaultPaper === '80mm')>Thermal 80mm</option>
                    <option value="58mm" @selected($defaultPaper === '58mm')>Thermal 58mm</option>
                </select>
            </div>
            <div class="flex items-center justify-between gap-2">
                <flux:button type="button" wire:click="closeReceiptModal" variant="subtle" size="sm">
                    Tutup
                </flux:button>
                <div class="flex items-center gap-2">
                    <flux:button
                        type="button"
                        onclick="const s = document.getElementById('kasir-paper-size')?.value || '{{ $defaultPaper }}'; window.printThermalReceipt('kasir-receipt-print-area', s);"
                        variant="primary"
                        size="sm"
                        class="bg-emerald-700 hover:bg-emerald-800 text-white"
                        icon="printer">
                        Cetak Struk Sekarang
                    </flux:button>
                </div>
            </div>
        </div>
    </flux:modal>
</div>