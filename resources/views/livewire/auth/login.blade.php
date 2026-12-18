<x-layouts::auth :title="__('Masuk')">
    <div class="flex flex-col gap-5">
        <div class="space-y-1">
            <h1 class="text-xl font-bold tracking-tight text-zinc-900 dark:text-zinc-100">
                Masuk ke Sistem
            </h1>
            <p class="text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed">
                Masuk menggunakan akun kasir atau admin.
            </p>
        </div>

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form
            method="POST"
            action="{{ route('login.store') }}"
            x-data="{ submitting: false }"
            @submit="submitting = true"
            class="flex flex-col gap-4">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                label="Email"
                :value="old('email')"
                type="email"
                icon="envelope"
                required
                autofocus
                autocomplete="email"
                placeholder="kasir@contoh.com" />

            <!-- Password -->
            <flux:input
                name="password"
                label="Kata Sandi"
                type="password"
                icon="lock-closed"
                required
                autocomplete="current-password"
                placeholder="Masukkan kata sandi"
                viewable />

            <!-- Remember Me -->
            <div class="pt-0.5">
                <flux:checkbox name="remember" label="Ingat saya" :checked="old('remember')" />
            </div>

            <div class="pt-2">
                <flux:button
                    type="submit"
                    variant="primary"
                    data-test="login-button"
                    ::disabled="submitting"
                    class="w-full min-h-11 bg-emerald-700 hover:bg-emerald-800 text-white font-semibold">
                    <span x-show="!submitting">Masuk</span>
                    <span x-show="submitting" x-cloak>Memverifikasi...</span>
                </flux:button>
            </div>
        </form>
    </div>
</x-layouts::auth>