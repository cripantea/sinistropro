<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>SinistroPro</title>

        <!-- Favicon -->
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap" rel="stylesheet" />

        <meta name="meta-pixel" content="{{ config('services.meta.pixel_id') }}">
        {{-- Tracciamento delle sole pagine pubbliche (resources/js/tracking.ts). ID vuoto = strumento spento. --}}
        <meta name="ga4-id" content="{{ config('services.ga4.measurement_id') }}">
        <meta name="ga4-advanced-consent" content="{{ config('services.ga4.advanced_consent_mode') ? '1' : '' }}">
        <meta name="umami-src" content="{{ config('services.umami.script_url') }}">
        <meta name="umami-website-id" content="{{ config('services.umami.website_id') }}">
        <meta name="umami-domains" content="{{ config('services.umami.domains') }}">

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.ts', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
