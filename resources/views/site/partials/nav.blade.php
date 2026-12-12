@php
    $navLinks = [
        ['href' => route('home').'#plataforma', 'label' => 'Plataforma'],
        ['href' => route('home').'#agentes', 'label' => 'Agentes de IA'],
        ['href' => route('home').'#modulos', 'label' => 'Módulos'],
        ['href' => route('home').'#campo', 'label' => 'Campo'],
        ['href' => route('home').'#seguranca', 'label' => 'Segurança'],
        ['href' => route('home').'#faq', 'label' => 'FAQ'],
    ];
@endphp
<header data-site-nav class="site-nav fixed inset-x-0 top-0 z-50">
    <nav class="site-container flex h-[72px] items-center justify-between gap-6" aria-label="Principal">
        <a href="{{ route('home') }}" class="flex items-center" aria-label="Gestão Hub — início">
            <img src="{{ asset('images/branding/gestao-hub-logo-header.svg') }}" alt="Gestão Hub — ERP Agêntico" class="h-10 w-auto dark:hidden">
            <img src="{{ asset('images/branding/gestao-hub-logo-header-dark.svg') }}" alt="Gestão Hub — ERP Agêntico" class="hidden h-10 w-auto dark:block">
        </a>

        <ul class="hidden items-center gap-1 lg:flex">
            @foreach ($navLinks as $link)
                <li>
                    <a href="{{ $link['href'] }}" class="rounded-full px-3.5 py-2 text-sm font-medium text-slate-700 dark:text-slate-300 transition hover:bg-slate-900/[0.05] dark:hover:bg-white/[0.06] hover:text-slate-900 dark:hover:text-white">{{ $link['label'] }}</a>
                </li>
            @endforeach
        </ul>

        <div class="hidden items-center gap-2 lg:flex">
            <button type="button" data-theme-toggle class="flex h-10 w-10 items-center justify-center rounded-full border border-slate-900/10 text-slate-700 transition hover:bg-slate-900/[0.05] dark:border-white/10 dark:text-slate-300 dark:hover:bg-white/[0.06]" aria-label="Alternar tema claro/escuro">
                <span class="theme-icon-light">@include('site.partials.icon', ['name' => 'moon', 'class' => 'h-[18px] w-[18px]'])</span>
                <span class="theme-icon-dark">@include('site.partials.icon', ['name' => 'sun', 'class' => 'h-[18px] w-[18px]'])</span>
            </button>
            <button type="button" data-open-tenant class="rounded-full px-4 py-2 text-sm font-semibold text-slate-800 dark:text-slate-200 transition hover:text-slate-900 dark:hover:text-white">
                Entrar
            </button>
            <a href="{{ route('home') }}#contato" class="btn-primary !px-5 !py-2.5">
                Agendar demonstração
            </a>
        </div>

        <div class="flex items-center gap-2 lg:hidden">
            <button type="button" data-theme-toggle class="flex h-10 w-10 items-center justify-center rounded-full border border-slate-900/10 text-slate-700 transition hover:bg-slate-900/[0.05] dark:border-white/10 dark:text-slate-300 dark:hover:bg-white/[0.06]" aria-label="Alternar tema claro/escuro">
                <span class="theme-icon-light">@include('site.partials.icon', ['name' => 'moon', 'class' => 'h-[18px] w-[18px]'])</span>
                <span class="theme-icon-dark">@include('site.partials.icon', ['name' => 'sun', 'class' => 'h-[18px] w-[18px]'])</span>
            </button>
            <button type="button" data-mobile-toggle aria-expanded="false" aria-controls="mobile-menu" class="flex h-10 w-10 items-center justify-center rounded-full border border-slate-900/10 text-slate-900 dark:border-white/10 dark:text-white">
            <span class="sr-only">Abrir menu</span>
            @include('site.partials.icon', ['name' => 'menu'])
        </button>
        </div>
    </nav>

    <div id="mobile-menu" data-mobile-panel class="mobile-panel absolute inset-x-0 top-[72px] h-[calc(100vh-72px)] border-t border-slate-900/10 dark:border-white/10 bg-white/95 dark:bg-[#040814]/95 backdrop-blur-xl lg:hidden">
        <ul class="site-container flex flex-col gap-1 py-6">
            @foreach ($navLinks as $link)
                <li>
                    <a href="{{ $link['href'] }}" class="block rounded-xl px-3 py-3 text-lg font-medium text-slate-800 dark:text-slate-200 hover:bg-slate-900/[0.05] dark:hover:bg-white/[0.05]">{{ $link['label'] }}</a>
                </li>
            @endforeach
            <li class="mt-4 grid gap-3">
                <button type="button" data-open-tenant class="btn-ghost w-full">Entrar na minha empresa</button>
                <a href="{{ route('home') }}#contato" class="btn-primary w-full">Agendar demonstração</a>
            </li>
        </ul>
    </div>
</header>
