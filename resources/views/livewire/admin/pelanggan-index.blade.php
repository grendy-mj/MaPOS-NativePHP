<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-zinc-200 dark:border-zinc-800">
        <div>
            <flux:heading size="xl" level="1">Pelanggan, Member & Piutang</flux:heading>
            <flux:subheading>Kelola kartu member, poin loyalitas belanja, limit kredit bon, serta cicilan pelunasan piutang pelanggan.</flux:subheading>
        </div>
        <div class="flex items-center gap-2">
            <flux:button type="button" wire:click="openCreateModal" variant="primary" icon="user-plus">
                Tambah Member
            </flux:button>
        </div>
    </div>

    <!-- 3 Kartu Ringkasan -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                <span>Total Member Terdaftar</span>
                <flux:icon name="users" class="size-4 text-zinc-500 dark:text-zinc-400" />
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums text-zinc-900 dark:text-zinc-100">{{ number_format($totalMember) }}</div>
            <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Pelanggan aktif</div>
        </div>

        <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                <span>Total Piutang (Bon) Berjalan</span>
                <flux:icon name="clock" class="size-4 text-amber-600 dark:text-amber-400" />
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums {{ $totalPiutang > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-zinc-900 dark:text-zinc-100' }}">
                Rp {{ number_format($totalPiutang, 0, ',', '.') }}
            </div>
            <div class="text-[11px] text-zinc-600 dark:text-zinc-400">Tagihan pelanggan belum lunas</div>
        </div>

        <div class="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs space-y-1">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                <span>Total Poin Loyalitas Aktif</span>
                <flux:icon name="star" class="size-4 text-emerald-700 dark:text-emerald-400" />
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums text-emerald-700 dark:text-emerald-400">{{ number_format($totalPoinAktif) }} poin</div>
            <div class="text-[11px] text-zinc-600 dark:text-zinc-400">1 poin per Rp 10.000 belanja lunas</div>
        </div>
    </div>

    <!-- Filter -->
    <flux:card class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex-1">
            <flux:input wire:model.live.debounce.300ms="search" aria-label="Cari pelanggan atau member" placeholder="Cari kode member, nama, atau nomor HP..." icon="magnifying-glass" size="sm" clearable />
        </div>
        <div>
            <select aria-label="Filter status piutang" wire:model.live="filterPiutang" class="w-full sm:w-auto text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-zinc-900 dark:text-zinc-100">
                <option value="">Semua Member</option>
                <option value="piutang">Hanya yang Punya Piutang (Bon)</option>
            </select>
        </div>
    </flux:card>

    <!-- Tabel Pelanggan -->
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-xl overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs whitespace-nowrap">
                <thead class="bg-zinc-50 dark:bg-zinc-800 border-b border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-400 font-semibold uppercase text-[11px]">
                    <tr>
                        <th class="p-3">Kode Member</th>
                        <th class="p-3">Nama Pelanggan & Kontak</th>
                        <th class="p-3 text-center">Poin</th>
                        <th class="p-3 text-right">Limit Bon</th>
                        <th class="p-3 text-right">Piutang Berjalan</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse($customers as $c)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/40 transition">
                        <td class="p-3 font-mono font-bold text-zinc-900 dark:text-zinc-100">
                            {{ $c->kode_member }}
                        </td>
                        <td class="p-3">
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $c->nama }}</div>
                            <div class="text-[11px] font-mono text-zinc-600 dark:text-zinc-400">
                                {{ $c->telepon ?: '-' }} {{ $c->alamat ? '• '.\Illuminate\Support\Str::limit($c->alamat, 35) : '' }}
                            </div>
                        </td>
                        <td class="p-3 text-center font-mono tabular-nums font-bold text-emerald-700 dark:text-emerald-400">
                            {{ number_format($c->poin) }}
                        </td>
                        <td class="p-3 text-right font-mono tabular-nums text-zinc-600 dark:text-zinc-400">
                            Rp {{ number_format($c->limit_kredit, 0, ',', '.') }}
                        </td>
                        <td class="p-3 text-right font-mono tabular-nums font-bold {{ $c->piutang_berjalan > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-zinc-600 dark:text-zinc-400' }}">
                            Rp {{ number_format($c->piutang_berjalan, 0, ',', '.') }}
                        </td>
                        <td class="p-3 text-right space-x-1">
                            @if($c->piutang_berjalan > 0)
                            <flux:button type="button" wire:click="openPaymentModal('{{ $c->id }}')" size="xs" variant="primary" icon="banknotes" class="bg-emerald-700 hover:bg-emerald-800 text-white">
                                Bayar Bon
                            </flux:button>
                            @endif
                            <flux:button type="button" wire:click="openEditModal('{{ $c->id }}')" size="xs" variant="subtle" icon="pencil-square" aria-label="Edit member {{ $c->nama }}" title="Edit" />
                            <flux:button type="button" wire:click="delete('{{ $c->id }}')" wire:confirm="Hapus member {{ $c->nama }}?" size="xs" variant="danger" icon="trash" aria-label="Hapus member {{ $c->nama }}" title="Hapus" />
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="p-8 text-center text-xs text-zinc-600 dark:text-zinc-400">
                            Belum ada data pelanggan/member yang sesuai.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
        <div class="p-3 border-t border-zinc-200 dark:border-zinc-800">
            {{ $customers->links() }}
        </div>
        @endif
    </div>

    <!-- Modal Form Member -->
    <flux:modal wire:model="showFormModal" class="md:w-[460px] space-y-4">
        <div>
            <flux:heading size="lg">{{ $isEditing ? 'Edit Data Member' : 'Daftarkan Member Baru' }}</flux:heading>
            <flux:subheading>Member dapat mengumpulkan poin belanja dan bertransaksi tempo sesuai limit kredit.</flux:subheading>
        </div>

        <form wire:submit="saveCustomer" class="space-y-3 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="cust-kode" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Kode Member *</label>
                    <flux:input id="cust-kode" wire:model="kode_member" size="sm" class="font-mono" required />
                    @error('kode_member') <span class="text-rose-600 dark:text-rose-400 text-[11px]">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="cust-telp" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">No. HP / WhatsApp</label>
                    <flux:input id="cust-telp" wire:model="telepon" size="sm" placeholder="08xxxxxxxxxx" />
                </div>
            </div>

            <div>
                <label for="cust-nama" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Nama Lengkap *</label>
                <flux:input id="cust-nama" wire:model="nama" size="sm" required />
                @error('nama') <span class="text-rose-600 dark:text-rose-400 text-[11px]">{{ $message }}</span> @enderror
            </div>

            <div>
                <label for="cust-limit" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Limit Kredit Bon / Tempo (Rp) *</label>
                <flux:input id="cust-limit" type="number" step="10000" min="0" wire:model="limit_kredit" size="sm" class="font-mono" />
                <span class="text-[11px] text-zinc-600 dark:text-zinc-400">Isi 0 jika pelanggan hanya boleh transaksi tunai/QRIS/transfer.</span>
                @error('limit_kredit') <span class="text-rose-600 dark:text-rose-400 text-[11px]">{{ $message }}</span> @enderror
            </div>

            <div>
                <label for="cust-alamat" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Alamat</label>
                <textarea id="cust-alamat" wire:model="alamat" rows="2" class="w-full text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 p-2"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-800">
                <flux:button type="button" wire:click="$set('showFormModal', false)" variant="ghost" size="sm">Batal</flux:button>
                <flux:button type="submit" variant="primary" size="sm">Simpan Member</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Modal Bayar Cicilan Piutang -->
    <flux:modal wire:model="showPaymentModal" class="md:w-[480px] space-y-4">
        <div>
            <flux:heading size="lg">Pembayaran Piutang / Bon Pelanggan</flux:heading>
            @if($payingCustomer)
            <flux:subheading>{{ $payingCustomer->nama }} &bull; Total Piutang: <strong>Rp {{ number_format($payingCustomer->piutang_berjalan, 0, ',', '.') }}</strong></flux:subheading>
            @endif
        </div>

        <form wire:submit="savePiutangPayment" class="space-y-3 text-xs">
            <div>
                <label for="cust-sale-id" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Pilih Nota Bon *</label>
                <select id="cust-sale-id" wire:model.live="selectedSaleId" class="w-full text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 px-3 py-2 font-mono">
                    @foreach($unpaidSales as $us)
                    <option value="{{ $us->id }}">{{ $us->no_transaksi }} ({{ $us->waktu->format('d/m/Y') }}) - Sisa: Rp {{ number_format($us->sisa_piutang, 0, ',', '.') }}</option>
                    @endforeach
                </select>
                @error('selectedSaleId') <span class="text-rose-600 dark:text-rose-400 text-[11px]">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="cust-pay-amt" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Nominal Bayar (Rp) *</label>
                    <flux:input id="cust-pay-amt" type="number" step="100" min="100" wire:model="paymentAmount" size="sm" class="font-mono font-bold" required />
                    @error('paymentAmount') <span class="text-rose-600 dark:text-rose-400 text-[11px]">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="cust-pay-method" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Metode Pembayaran *</label>
                    <select id="cust-pay-method" wire:model="paymentMethod" class="w-full text-xs rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 px-3 py-2">
                        <option value="cash">Tunai</option>
                        <option value="transfer">Transfer Bank</option>
                        <option value="qris">QRIS</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="cust-pay-note" class="block font-medium text-zinc-700 dark:text-zinc-300 mb-1">Catatan (Opsional)</label>
                <flux:input id="cust-pay-note" wire:model="paymentNote" size="sm" placeholder="Contoh: Cicilan tahap 1 / Pelunasan" />
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-800">
                <flux:button type="button" wire:click="$set('showPaymentModal', false)" variant="ghost" size="sm">Batal</flux:button>
                <flux:button type="submit" variant="primary" size="sm" class="bg-emerald-700 hover:bg-emerald-800 text-white">Simpan Pembayaran</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
