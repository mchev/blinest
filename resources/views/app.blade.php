<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @production
            @if ($serveAds ?? true)
            <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ config('ads.client_id') }}"
                crossorigin="anonymous"></script>
            @endif
        @endproduction

        <meta charset="utf-8">
        <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
        <link rel="stylesheet" href="https://fonts.bunny.net/css?family=poppins:300">
        @head

        @production
            <!-- Google tag (gtag.js) -->
            <script async src="https://www.googletagmanager.com/gtag/js?id=G-4YLB1LND9B"></script>
            <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());

            gtag('config', 'G-4YLB1LND9B');
            </script>
        @endproduction

        <script src="https://cdn.jsdelivr.net/npm/lamejs@1.2.1/lame.all.js"></script>

        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @routes()
        <x-inertia::head />
    </head>
    <body class="font-sans antialiased bg-surface-base">
        <x-inertia::app />
        @if (! empty($seoLandingHtml))
            {!! $seoLandingHtml !!}
        @endif
    </body>
</html>
