<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

@php
    $displayAppName = \App\Models\StoreProfile::displayAppName();
    $cleanTitle = filled($title ?? null)
        ? trim((string) preg_replace('/\s*-\s*MaPOS$/i', '', trim((string) $title)))
        : '';
    if ($cleanTitle !== '' && $displayAppName !== null) {
        $resolvedTitle = $cleanTitle.' - '.$displayAppName;
    } elseif ($cleanTitle !== '') {
        $resolvedTitle = $cleanTitle;
    } else {
        $resolvedTitle = $displayAppName ?? config('app.name', 'MaPOS');
    }
@endphp
<title>{{ $resolvedTitle }}</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
