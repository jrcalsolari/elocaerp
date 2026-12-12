<!DOCTYPE html>
<html lang="pt-BR" class="scroll-smooth dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', 'Gestão Hub — ERP Agêntico')</title>
        <meta name="description" content="@yield('description', 'Gestão Hub é o ERP agêntico para locação, comércio e serviços: agentes de IA em cada tela, financeiro, fiscal, estoque e serviços de campo em uma única plataforma.')">
        <meta name="theme-color" content="#040814">
        <script>
            (function () {
                try {
                    if (localStorage.getItem('gestaohub-site-theme') === 'light') {
                        document.documentElement.classList.remove('dark');
                        document.querySelector('meta[name="theme-color"]').setAttribute('content', '#f7f9fd');
                    }
                } catch (e) {}
            })();
        </script>
        <link rel="canonical" href="{{ url()->current() }}">

        <meta property="og:type" content="website">
        <meta property="og:locale" content="pt_BR">
        <meta property="og:site_name" content="Gestão Hub">
        <meta property="og:title" content="@yield('title', 'Gestão Hub — ERP Agêntico')">
        <meta property="og:description" content="Agentes de IA em cada tela. Locação, comercial, estoque, financeiro, fiscal e campo em uma plataforma.">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ asset('images/branding/og-image.png') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="Gestão Hub — ERP Agêntico">
        <meta name="twitter:card" content="summary_large_image">

        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="icon" href="{{ asset('images/branding/favicon.png') }}" type="image/png" sizes="256x256">
        <link rel="apple-touch-icon" href="{{ asset('images/branding/apple-touch-icon.png') }}">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter-tight:400,500,600,700|instrument-serif:400i|jetbrains-mono:400,500&display=swap" rel="stylesheet">

        <script type="application/ld+json">
            {!! json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => 'Gestão Hub',
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web, Android, iOS',
                'description' => 'ERP agêntico com agentes de IA em cada tela para locação, comércio e serviços.',
                'url' => url('/'),
                'inLanguage' => 'pt-BR',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>

        @vite(['resources/js/site/main.js'])
    </head>
    <body class="site min-h-screen overflow-x-hidden">
        <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-full focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-slate-900">Pular para o conteúdo</a>

        @yield('content')
    </body>
</html>
