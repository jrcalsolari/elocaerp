<footer class="relative border-t border-slate-900/10 bg-white pb-12 pt-20 dark:border-white/[0.07] dark:bg-transparent">
    <div class="site-container">
        <div class="grid gap-12 md:grid-cols-[1.4fr_1fr_1fr_1fr]">
            <div>
                <a href="{{ route('home') }}" class="inline-flex" aria-label="Gestão Hub — início">
                    <img src="{{ asset('images/branding/gestao-hub-logo-horizontal.svg') }}" alt="Gestão Hub — ERP Agêntico" class="h-12 w-auto dark:hidden">
                    <img src="{{ asset('images/branding/gestao-hub-logo-horizontal-dark.svg') }}" alt="Gestão Hub — ERP Agêntico" class="hidden h-12 w-auto dark:block">
                </a>
                <p class="mt-5 max-w-xs text-sm leading-relaxed text-slate-500">O ERP agêntico para empresas que alugam, vendem e atendem. Agentes de IA em cada tela, você no controle de cada decisão.</p>
            </div>
            @foreach ([
                'Produto' => [[route('home').'#plataforma', 'Plataforma'], [route('home').'#agentes', 'Agentes de IA'], [route('home').'#modulos', 'Módulos'], [route('home').'#campo', 'Serviços de campo']],
                'Empresa' => [[route('home').'#seguranca', 'Segurança'], [route('home').'#faq', 'Perguntas frequentes'], [route('home').'#contato', 'Contato']],
            ] as $heading => $links)
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ $heading }}</p>
                    <ul class="mt-5 space-y-3 text-sm">
                        @foreach ($links as [$href, $label])
                            <li><a href="{{ $href }}" class="text-slate-600 dark:text-slate-400 transition hover:text-slate-900 dark:hover:text-white">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Acesso</p>
                <ul class="mt-5 space-y-3 text-sm">
                    <li><button type="button" data-open-tenant class="text-slate-600 dark:text-slate-400 transition hover:text-slate-900 dark:hover:text-white">Entrar na minha empresa</button></li>
                    <li><a href="{{ route('home') }}#contato" class="text-slate-600 dark:text-slate-400 transition hover:text-slate-900 dark:hover:text-white">Agendar demonstração</a></li>
                    <li><a href="{{ route('site.privacy') }}" class="text-slate-600 dark:text-slate-400 transition hover:text-slate-900 dark:hover:text-white">Política de Privacidade</a></li>
                </ul>
            </div>
        </div>

        <div class="mt-16 flex flex-col items-center justify-between gap-4 border-t border-slate-900/10 dark:border-white/[0.06] pt-8 text-xs text-slate-500 dark:text-slate-600 sm:flex-row">
            <p>© {{ now()->year }} Gestão Hub. Todos os direitos reservados. · <a href="{{ route('site.privacy') }}" class="transition hover:text-slate-900 dark:hover:text-white">Privacidade</a></p>
            <p class="flex items-center gap-2"><span class="live-dot !h-1.5 !w-1.5"></span> Feito no Brasil, com agentes de IA trabalhando 24 horas.</p>
        </div>
    </div>
</footer>
