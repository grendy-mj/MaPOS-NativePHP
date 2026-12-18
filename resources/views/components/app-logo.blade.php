@props([
    'sidebar' => false,
])

@php $storeLogoUrl = \App\Models\StoreProfile::logoUrl(); @endphp

<a {{ $attributes->class(['flex h-10 min-w-0 items-center gap-2 px-2 text-base font-extrabold tracking-tight text-zinc-900 dark:text-zinc-100 truncate']) }} data-flux-sidebar-brand>
    @if($storeLogoUrl)
        <img src="{{ $storeLogoUrl }}" alt="{{ config('app.name', 'MaPOS') }}" class="size-7 shrink-0 rounded object-contain" />
    @endif
    <span class="truncate">{{ config('app.name', 'MaPOS') }}</span>
</a>
