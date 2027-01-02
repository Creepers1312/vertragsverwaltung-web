<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-darstellung="{{ auth()->user()?->darstellung ?? 'dunkel' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-inertia::head />
</head>
<body>
    <x-inertia::app />
</body>
</html>
