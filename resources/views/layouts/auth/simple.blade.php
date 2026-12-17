<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100 font-sans">
        <div class="flex min-h-svh flex-col items-center justify-center px-4 py-8 sm:px-6">
            <div class="w-full max-w-[420px]">
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900 sm:p-8">
                    <div class="mb-6 flex items-center gap-3 border-b border-zinc-200 pb-5 dark:border-zinc-800">
                        @if($storeLogoUrl = \App\Models\StoreProfile::logoUrl())
                            <img src="{{ $storeLogoUrl }}" alt="{{ config('app.name', 'MaPOS') }}" class="size-9 shrink-0 rounded-lg object-contain" />
                        @endif
                        <div>
                            <div class="text-sm font-extrabold tracking-tight text-zinc-900 dark:text-zinc-100 leading-tight">
                                {{ config('app.name', 'MaPOS') }}
                            </div>
                            <div class="text-xs font-sans text-zinc-600 dark:text-zinc-400">
                                Sistem Kasir &amp; Manajemen Toko
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-5">
                        {{ $slot }}
                    </div>
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
