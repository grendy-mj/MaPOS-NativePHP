<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">Pengaturan Tampilan</flux:heading>

    <x-settings.layout heading="Tampilan" subheading="Pilih tema warna tampilan aplikasi sesuai kenyamanan Anda">
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance">
            <flux:radio value="light" icon="sun">Terang</flux:radio>
            <flux:radio value="dark" icon="moon">Gelap</flux:radio>
            <flux:radio value="system" icon="computer-desktop">Ikuti Sistem</flux:radio>
        </flux:radio.group>
    </x-settings.layout>
</section>
