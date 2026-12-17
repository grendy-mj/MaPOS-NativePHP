<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-zinc-200 dark:border-zinc-800">
        <div>
            <flux:heading size="xl" level="1">Sinkronisasi Data &amp; Server</flux:heading>
            <flux:subheading>Kirim data penjualan dan perbarui daftar barang antara kasir dengan server pusat.</flux:subheading>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button type="button" wire:click="openSyncConfig" variant="subtle" icon="cog-6-tooth">
                Atur Server
            </flux:button>
            <flux:button type="button" wire:click="testConnection" variant="subtle" icon="signal" wire:loading.attr="disabled">
                Uji Koneksi
            </flux:button>
            <flux:button type="button" wire:click="runFullSync" variant="primary" icon="arrow-path" wire:loading.attr="disabled">
                Sinkronisasi Penuh
            </flux:button>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <flux:card class="p-4 space-y-1.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">Status &amp; Alamat Server</div>
            <div class="text-sm font-mono font-bold text-zinc-900 dark:text-zinc-100 break-all">{{ $serverUrl }}</div>
            <div class="flex items-center gap-2 text-xs">
                <span class="px-2 py-0.5 rounded font-semibold {{ $serverOnline === true ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300' : ($serverOnline === false ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300') }}">
                    {{ $serverOnline === true ? 'TERHUBUNG' : ($serverOnline === false ? 'TERPUTUS' : 'BELUM DICEK') }}
                </span>
                <span class="text-zinc-600 dark:text-zinc-400 font-mono">{{ $branchName }} ({{ $branchId }})</span>
            </div>
        </flux:card>

        <flux:card class="p-4 space-y-1.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">Antrean Transaksi Penjualan</div>
            <div class="text-2xl font-black font-mono tabular-nums {{ $unsyncedSalesCount > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                {{ number_format($unsyncedSalesCount) }} Nota Belum Terkirim
            </div>
            <div class="text-xs text-zinc-600 dark:text-zinc-400 font-mono">
                {{ number_format($syncedSalesCount) }} transaksi sudah terkirim
            </div>
        </flux:card>

        <flux:card class="p-4 space-y-2">
            <div class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">Sinkronisasi Sebagian</div>
            <div class="flex flex-wrap gap-2">
                <flux:button type="button" wire:click="pushPendingSales" size="xs" variant="subtle" icon="arrow-up-tray" wire:loading.attr="disabled">
                    Kirim Penjualan ke Server
                </flux:button>
                <flux:button type="button" wire:click="pullMasterCatalog" size="xs" variant="subtle" icon="arrow-down-tray" wire:loading.attr="disabled">
                    Ambil Data Terbaru
                </flux:button>
            </div>
            @if($lastServerTime)
            <div class="text-[11px] font-mono text-zinc-600 dark:text-zinc-400">Waktu Server: {{ $lastServerTime }}</div>
            @endif
        </flux:card>
    </div>

    @if($lastSyncSummary || $lastStatusMessage)
    <div class="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 text-xs space-y-1">
        <div class="font-bold text-zinc-800 dark:text-zinc-200">Catatan Aktivitas Terakhir</div>
        @if($lastStatusMessage)
        <div class="text-zinc-600 dark:text-zinc-400 font-mono">{{ $lastStatusMessage }}</div>
        @endif
        @if($lastSyncSummary)
        <div class="text-zinc-800 dark:text-zinc-200 font-medium">{{ $lastSyncSummary }}</div>
        @endif
    </div>
    @endif

    <flux:card class="p-4 space-y-3">
        <div class="text-xs font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">Cakupan Data Lokal Siap Sinkron</div>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3 text-xs">
            <div class="p-2.5 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/50">
                <div class="text-zinc-600 dark:text-zinc-400">Produk</div>
                <div class="text-lg font-mono tabular-nums font-bold">{{ $counts['products'] }}</div>
            </div>
            <div class="p-2.5 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/50">
                <div class="text-zinc-600 dark:text-zinc-400">Member</div>
                <div class="text-lg font-mono tabular-nums font-bold">{{ $counts['customers'] }}</div>
            </div>
            <div class="p-2.5 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/50">
                <div class="text-zinc-600 dark:text-zinc-400">Shift Kasir</div>
                <div class="text-lg font-mono tabular-nums font-bold">{{ $counts['cash_shifts'] }}</div>
            </div>
            <div class="p-2.5 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/50">
                <div class="text-zinc-600 dark:text-zinc-400">Pembelian & Retur</div>
                <div class="text-lg font-mono tabular-nums font-bold">{{ $counts['purchases'] + $counts['returns'] }}</div>
            </div>
            <div class="p-2.5 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/50">
                <div class="text-zinc-600 dark:text-zinc-400">Gaji &amp; Pengeluaran</div>
                <div class="text-lg font-mono tabular-nums font-bold">{{ $counts['payrolls'] + $counts['pengeluarans'] }}</div>
            </div>
        </div>
    </flux:card>

    <flux:card class="p-4 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-zinc-200 dark:border-zinc-800">
            <div>
                <div class="text-sm font-bold text-zinc-900 dark:text-zinc-100">Cadangan Data Lokal</div>
                <div class="text-xs text-zinc-600 dark:text-zinc-400 font-mono break-all">
                    Lokasi file: {{ $sqlitePath }}
                    @if($sqliteSizeKb !== null)
                    &bull; {{ number_format($sqliteSizeKb, 1) }} KB &bull; Diperbarui {{ $sqliteModifiedAt }}
                    @endif
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:button type="button" wire:click="createLocalBackup" variant="subtle" size="sm" icon="archive-box">
                    Buat Cadangan Sekarang
                </flux:button>
                <flux:button type="button" wire:click="downloadSqliteBackup" variant="primary" size="sm" icon="arrow-down-tray">
                    Unduh File Cadangan
                </flux:button>
            </div>
        </div>

        @if(!empty($backups))
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="text-[11px] uppercase text-zinc-600 dark:text-zinc-400 border-b border-zinc-200 dark:border-zinc-800">
                    <tr>
                        <th class="py-2 pr-3">Nama File Cadangan</th>
                        <th class="py-2 px-3">Waktu Dibuat</th>
                        <th class="py-2 px-3 text-right">Ukuran</th>
                        <th class="py-2 pl-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach($backups as $b)
                    <tr>
                        <td class="py-2 pr-3 font-mono font-semibold text-zinc-800 dark:text-zinc-200">{{ $b['name'] }}</td>
                        <td class="py-2 px-3 font-mono text-zinc-600 dark:text-zinc-400">{{ $b['modified_at'] }}</td>
                        <td class="py-2 px-3 text-right font-mono tabular-nums">{{ number_format($b['size_kb'], 1) }} KB</td>
                        <td class="py-2 pl-3 text-right space-x-1">
                            <flux:button type="button" wire:click="downloadSavedBackup('{{ $b['name'] }}')" size="xs" variant="subtle" icon="arrow-down-tray">Unduh</flux:button>
                            <flux:button type="button" wire:click="deleteBackup('{{ $b['name'] }}')" wire:confirm="Hapus file cadangan {{ $b['name'] }}?" size="xs" variant="danger" icon="trash" aria-label="Hapus cadangan {{ $b['name'] }}" title="Hapus" />
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <div class="text-xs text-zinc-600 dark:text-zinc-400">Belum ada file cadangan yang tersimpan.</div>
        @endif
    </flux:card>

    <!-- Modal Pengaturan Koneksi Server Sync -->
    <flux:modal wire:model="showSyncConfigModal" class="md:w-[480px] space-y-4">
        <div>
            <flux:heading size="lg">Pengaturan Server Sinkronisasi</flux:heading>
            <flux:subheading>Pengaturan disimpan aman di perangkat ini dan langsung berlaku setelah disimpan.</flux:subheading>
        </div>

        <form wire:submit="saveSyncConfig" class="space-y-3 text-xs">
            <div>
                <label for="sync-url" class="block font-semibold text-zinc-700 dark:text-zinc-300 mb-1">Alamat Server</label>
                <flux:input id="sync-url" wire:model="syncServerUrl" type="url" size="sm" placeholder="https://pos.domainanda.com" class="font-mono" required />
                @error('syncServerUrl') <p class="text-rose-600 dark:text-rose-400 text-[11px] mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="sync-branch-id" class="block font-semibold text-zinc-700 dark:text-zinc-300 mb-1">Kode Cabang / Kasir</label>
                    <flux:input id="sync-branch-id" wire:model="syncBranchId" size="sm" placeholder="kasir-utama / cab2" class="font-mono" required />
                    @error('syncBranchId') <p class="text-rose-600 dark:text-rose-400 text-[11px] mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="sync-branch-name" class="block font-semibold text-zinc-700 dark:text-zinc-300 mb-1">Nama Cabang</label>
                    <flux:input id="sync-branch-name" wire:model="syncBranchName" size="sm" placeholder="Cabang Utama" required />
                    @error('syncBranchName') <p class="text-rose-600 dark:text-rose-400 text-[11px] mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="sync-token" class="block font-semibold text-zinc-700 dark:text-zinc-300 mb-1">
                    Kunci Akses Server Baru {{ $hasCustomToken ? '(Kosongkan jika tidak diubah)' : '' }}
                </label>
                <flux:input id="sync-token" wire:model="syncApiToken" type="password" size="sm" placeholder="{{ $hasCustomToken ? 'Kosongkan jika tidak diubah' : 'Kosongkan untuk pakai token bawaan, atau isi token baru' }}" autocomplete="new-password" viewable />
                @error('syncApiToken') <p class="text-rose-600 dark:text-rose-400 text-[11px] mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="pt-2 border-t border-zinc-200 dark:border-zinc-800">
                <label for="sync-admin-pass" class="block font-semibold text-zinc-700 dark:text-zinc-300 mb-1">Konfirmasi Kata Sandi Admin *</label>
                <flux:input id="sync-admin-pass" wire:model="adminPassword" type="password" size="sm" placeholder="Masukkan kata sandi login Anda" autocomplete="current-password" required viewable />
                @error('adminPassword') <p class="text-rose-600 dark:text-rose-400 text-[11px] mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-between gap-2 pt-2">
                <flux:button type="button" wire:click="resetSyncConfig" variant="subtle" size="sm">
                    Reset ke Pengaturan Awal
                </flux:button>
                <div class="flex items-center gap-2">
                    <flux:button type="button" wire:click="$set('showSyncConfigModal', false)" variant="subtle" size="sm">Batal</flux:button>
                    <flux:button type="submit" variant="primary" size="sm">Simpan Konfigurasi</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
