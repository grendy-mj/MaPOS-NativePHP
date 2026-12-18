<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">Pengaturan Profil</flux:heading>

    <x-settings.layout heading="Profil" subheading="Ubah nama tampilan dan alamat email akun Anda">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" label="Nama Lengkap" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" label="Email" type="email" disabled autocomplete="email" />
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Email login dikunci untuk menjaga konsistensi sinkronisasi antara Web dan Desktop.</p>
            </div>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">Simpan</flux:button>
            </div>
        </form>
    </x-settings.layout>
</section>
