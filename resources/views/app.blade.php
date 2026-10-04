<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Caveat:wght@500&family=Dancing+Script:wght@500&family=Great+Vibes&display=swap" rel="stylesheet">
    <script>
        // Apply the stored theme before paint to avoid a flash.
        (function () {
            try {
                var t = localStorage.getItem('docspace.theme') || 'system';
                var dark = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            } catch (e) {}
        })();
    </script>
    <script>window.__DOCSPACE__ = @json(['appName' => config('app.name'), 'basePath' => config('docspace.frontend_path'), 'locales' => config('app.supported_locales')]);</script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/main.tsx'])
</head>
<body>
    <div id="app"></div>
    <noscript>{{ config('app.name') }} requires JavaScript.</noscript>
</body>
</html>
