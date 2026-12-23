@props(['title' => null, 'embedded' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    {{-- Lets conditional fields start hidden only when the script that shows them can run. --}}
    <script>document.documentElement.classList.add('js')</script>
    <x-assets />
</head>
<body class="{{ $embedded ? 'bg-white' : 'min-h-screen bg-zinc-50' }} text-zinc-900 antialiased">
    <main id="main" class="mx-auto max-w-xl px-4 {{ $embedded ? 'py-4' : 'py-10' }}">
        {{ $slot }}
    </main>
</body>
</html>
