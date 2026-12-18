<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">Pengaturan Keamanan</flux:heading>

    <x-settings.layout heading="Ubah Kata Sandi" subheading="Gunakan kata sandi yang panjang dan sulit ditebak agar akun Anda tetap aman">
        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6">
            <flux:input
                wire:model="current_password"
                label="Kata Sandi Saat Ini"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
            <flux:input
                wire:model="password"
                label="Kata Sandi Baru"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                label="Konfirmasi Kata Sandi"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-password-button">Simpan</flux:button>
            </div>
        </form>


    </x-settings.layout>

</section>
