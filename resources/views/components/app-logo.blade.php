@props([
    'sidebar' => false,
])

@php
    $storeLogoUrl = \App\Models\StoreProfile::logoUrl();
    $displayAppName = \App\Models\StoreProfile::displayAppName();
@endphp

<a aria-label="{{ $displayAppName ?? config('app.name', 'MaPOS') }}" {{ $attributes->class(['flex h-10 min-w-0 items-center gap-2 px-2 text-base font-extrabold tracking-tight text-zinc-900 dark:text-zinc-100 truncate']) }} data-flux-sidebar-brand>
    @if($storeLogoUrl)
        <img src="{{ $storeLogoUrl }}" alt="{{ $displayAppName ?? config('app.name', 'MaPOS') }}" class="size-7 shrink-0 rounded object-contain" />
    @endif
    @if($displayAppName !== null)
        <span class="truncate">{{ $displayAppName }}</span>
    @endif
</a>
