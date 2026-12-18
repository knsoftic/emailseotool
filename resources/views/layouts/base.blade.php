<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <script>
        // Apply the light/dark theme before the page paints. A logged-in user's saved
        // choice wins ("system" = follow the device); otherwise this browser's choice.
        (function () {
            var pref = @json($themePreference ?? null);
            var theme = pref === 'light' || pref === 'dark' ? pref : (pref === 'system' ? null : localStorage.getItem('theme'));
            if (theme !== 'light' && theme !== 'dark') {
                theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.setAttribute('data-bs-theme', theme);
        })();
    </script>
    <link rel="preload" href="{{ asset('vendor/fonts/ibm-plex-sans-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('vendor/fonts/fraunces-latin-standard-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/app.css') }}">
    @stack('styles')
</head>
<body class="@yield('body-class')" @isset($themeSaveUrl) data-theme-url="{{ $themeSaveUrl }}" @endisset>
    @yield('body')

    <script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/app.js') }}"></script>
    @stack('scripts')
</body>
</html>
