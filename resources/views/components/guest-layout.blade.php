<!DOCTYPE html>
<html lang="it" class="h-full bg-ink-50">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ config('app.name', 'Wi-Fire Panel') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans text-ink-800 antialiased">
    <div class="flex min-h-full flex-col items-center justify-center bg-gradient-to-br from-ink-950 via-ink-900 to-brand-950 px-4 py-10">
        <div class="mb-6 flex items-center gap-3 rounded-2xl bg-white px-4 py-2.5 shadow-lg shadow-black/20">
            <img src="{{ asset('images/wifire-logo.png') }}" alt="Wi-Fire" class="h-9 w-auto object-contain">
        </div>

        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white p-8 shadow-2xl shadow-black/30 ring-1 ring-black/5">
            {{ $slot }}
        </div>
    </div>
</body>
</html>
