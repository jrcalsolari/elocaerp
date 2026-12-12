<section class="relative isolate flex min-h-[100svh] items-center overflow-hidden pb-20 pt-32 lg:pt-28" aria-labelledby="hero-title">
    {{-- Fundo animado: aurora + grade + rede de agentes (canvas) --}}
    <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_80%_60%_at_70%_20%,#dbe8ff_0%,#f7f9fd_60%)] dark:bg-[radial-gradient(ellipse_80%_60%_at_70%_20%,#0b1a3d_0%,#040814_60%)]"></div>
        <div class="hero-aurora"><span></span><span></span><span></span></div>
        <div class="hero-grid"></div>
        <canvas data-agent-network class="absolute inset-0 h-full w-full"></canvas>
        <div class="hero-noise"></div>
        <div class="absolute inset-x-0 bottom-0 h-40 bg-gradient-to-b from-transparent to-[#f7f9fd] dark:to-[#040814]"></div>
        <div class="absolute inset-y-0 left-0 w-full bg-gradient-to-r from-[#f7f9fd]/90 via-[#f7f9fd]/40 to-transparent dark:from-[#040814]/90 dark:via-[#040814]/40 lg:w-2/3"></div>
    </div>

    <div class="site-container grid items-center gap-16 lg:grid-cols-[1.15fr_0.85fr]">
        <div>
            <p class="eyebrow hero-fade" style="animation-delay: 80ms">
                <span class="live-dot" aria-hidden="true"></span>
                <span class="hidden sm:inline">ERP Agêntico ·</span> IA embarcada em cada tela
            </p>

            <h1 id="hero-title" class="mt-7 text-[2.9rem] font-semibold leading-[0.98] tracking-[-0.045em] text-slate-900 dark:text-white sm:text-6xl lg:text-[5.2rem]">
                <span class="hero-title-line" style="animation-delay: 160ms">Seu ERP não deveria</span>
                <span class="hero-title-line" style="animation-delay: 280ms">só registrar.</span>
                <span class="hero-title-line pb-2" style="animation-delay: 400ms">
                    <span class="font-serif-accent text-gradient-ai pr-2 text-[1.12em]">Deveria agir.</span>
                </span>
            </h1>

            <p class="hero-fade mt-7 max-w-xl text-pretty text-lg leading-relaxed text-slate-600 dark:text-slate-300/90" style="animation-delay: 560ms">
                Locação, comercial, estoque, financeiro, fiscal e serviços de campo em uma plataforma onde
                <strong class="font-semibold text-slate-900 dark:text-white">agentes de IA entendem cada tela</strong>, executam o trabalho e pedem sua aprovação antes de mudar qualquer dado.
            </p>

            <div class="hero-fade mt-10 flex flex-col gap-3 sm:flex-row" style="animation-delay: 680ms">
                <a href="#contato" class="btn-primary !px-7 !py-3.5 text-[15px]">
                    Agendar demonstração
                    @include('site.partials.icon', ['name' => 'arrow-right', 'class' => 'h-4 w-4'])
                </a>
                <a href="#agentes" class="btn-ghost !px-7 !py-3.5 text-[15px]">
                    Ver os agentes em ação
                </a>
            </div>

            <ul class="hero-fade mt-12 grid max-w-xl grid-cols-2 gap-x-6 gap-y-3 text-sm text-slate-600 dark:text-slate-400" style="animation-delay: 820ms">
                @foreach (['Copiloto em cada tela', 'Aprovação humana em toda ação', 'NF-e · NFS-e · NFC-e', 'Apps para equipes de campo'] as $proof)
                    <li class="flex items-center gap-2.5">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-sky-400/10 text-sky-600 dark:text-sky-300">
                            @include('site.partials.icon', ['name' => 'check', 'class' => 'h-3 w-3', 'stroke' => 2.4])
                        </span>
                        {{ $proof }}
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Console do copiloto (demonstração animada) --}}
        <div class="dark hero-fade relative hidden md:block" style="animation-delay: 500ms">
            <div class="pointer-events-none absolute -inset-8 rounded-[2.5rem] bg-gradient-to-br from-sky-500/20 via-indigo-500/10 to-violet-500/20 blur-3xl" aria-hidden="true"></div>

            <div data-copilot class="copilot glass mockup-surface relative overflow-hidden rounded-3xl" role="img" aria-label="Demonstração: o copiloto financeiro encontra contratos a faturar e pede aprovação para emitir as faturas.">
                <div class="flex items-center justify-between border-b border-slate-900/10 dark:border-white/[0.07] px-5 py-3.5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-br from-sky-400 to-violet-500 text-white shadow-lg shadow-sky-500/30">
                            @include('site.partials.icon', ['name' => 'sparkles', 'class' => 'h-4 w-4', 'stroke' => 2])
                        </span>
                        <div class="leading-tight">
                            <p class="text-[13px] font-semibold text-slate-900 dark:text-white">Copiloto · Financeiro</p>
                            <p class="flex items-center gap-1.5 text-[11px] text-emerald-300/90"><span class="live-dot !h-1.5 !w-1.5"></span> pronto para ajudar</p>
                        </div>
                    </div>
                    <div class="flex gap-1.5" aria-hidden="true">
                        <span class="h-2.5 w-2.5 rounded-full bg-slate-900/[0.06] dark:bg-white/10"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-slate-900/[0.06] dark:bg-white/10"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-slate-900/[0.06] dark:bg-white/10"></span>
                    </div>
                </div>

                <div class="space-y-4 px-5 py-5 text-[13px]">
                    <div class="ml-auto max-w-[88%] rounded-2xl rounded-tr-md bg-gradient-to-br from-blue-500/90 to-indigo-600/90 px-4 py-3 text-white shadow-lg shadow-blue-900/30">
                        <span data-copilot-prompt data-text="Quais contratos de locação vencem esta semana e ainda não foram faturados?">Quais contratos de locação vencem esta semana e ainda não foram faturados?</span><span class="copilot-caret"></span>
                    </div>

                    <ul class="space-y-2 font-mono-ui text-[11.5px] text-slate-600 dark:text-slate-400">
                        @foreach ([
                            ['Consultando contratos ativos', 650],
                            ['Verificando o que já foi faturado', 750],
                            ['3 contratos encontrados · R$ 48.720,00', 550],
                        ] as [$label, $delay])
                            <li data-copilot-step data-delay="{{ $delay }}" class="flex items-center gap-2.5">
                                <span class="step-spinner"></span>
                                <span class="step-check h-3.5 w-3.5 items-center justify-center text-emerald-600 dark:text-emerald-300">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-3.5 w-3.5', 'stroke' => 2.6])</span>
                                {{ $label }}
                            </li>
                        @endforeach
                    </ul>

                    <div data-copilot-step data-delay="600" class="overflow-hidden rounded-2xl border border-slate-900/10 dark:border-white/[0.07] bg-slate-50 dark:bg-black/20">
                        @foreach ([
                            ['LOC-2048', 'Construtora Horizonte', 'R$ 21.400,00', 'Seg'],
                            ['LOC-2061', 'Prisma Eventos', 'R$ 15.870,00', 'Qua'],
                            ['LOC-2077', 'Andaimes Sul', 'R$ 11.450,00', 'Sex'],
                        ] as [$number, $client, $amount, $day])
                            <div class="flex items-center justify-between gap-3 border-b border-slate-900/10 dark:border-white/[0.05] px-4 py-2.5 last:border-0">
                                <div class="min-w-0">
                                    <p class="font-mono-ui text-[11px] text-sky-600 dark:text-sky-300/80">{{ $number }} · vence {{ $day }}</p>
                                    <p class="truncate font-medium text-slate-800 dark:text-slate-200">{{ $client }}</p>
                                </div>
                                <p class="shrink-0 font-semibold tabular-nums text-slate-900 dark:text-white">{{ $amount }}</p>
                            </div>
                        @endforeach
                    </div>

                    <div data-copilot-step data-delay="400" class="rounded-2xl border border-amber-300/20 bg-amber-300/[0.06] p-4">
                        <div class="copilot-pending items-center justify-between gap-4 sm:flex">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-700 dark:text-amber-200/90">Aguardando sua aprovação</p>
                                <p class="mt-1 text-slate-800 dark:text-slate-200">Emitir 3 faturas de locação e enviar boletos por e-mail</p>
                            </div>
                            <div class="mt-3 flex shrink-0 gap-2 sm:mt-0">
                                <span class="rounded-full border border-slate-900/10 dark:border-white/10 px-3 py-1.5 text-xs font-semibold text-slate-700 dark:text-slate-300">Revisar</span>
                                <span data-copilot-approve class="rounded-full bg-emerald-400 px-3.5 py-1.5 text-xs font-bold text-emerald-950 transition duration-200">Aprovar</span>
                            </div>
                        </div>
                        <div class="copilot-approved items-center gap-3 text-emerald-700 dark:text-emerald-200">
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-emerald-400/15">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4', 'stroke' => 2.4])</span>
                            <p><strong class="font-semibold text-slate-900 dark:text-white">Concluído.</strong> 3 faturas emitidas · boletos enviados · tudo registrado no histórico</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="glass mockup-surface absolute -bottom-6 -left-10 hidden items-center gap-3 rounded-2xl px-4 py-3 lg:flex" aria-hidden="true">
                <span class="icon-tile !h-9 !w-9">@include('site.partials.icon', ['name' => 'workflow', 'class' => 'h-4 w-4'])</span>
                <div class="leading-tight">
                    <p class="text-xs font-semibold text-slate-900 dark:text-white">Agente de cobrança</p>
                    <p class="text-[11px] text-slate-600 dark:text-slate-400">rodando em segundo plano</p>
                </div>
            </div>
        </div>
    </div>

    <a href="#plataforma" class="absolute bottom-8 left-1/2 hidden -translate-x-1/2 flex-col items-center gap-2 text-[11px] uppercase tracking-[0.25em] text-slate-500 transition hover:text-slate-700 dark:hover:text-slate-300 lg:flex" aria-label="Rolar para a plataforma">
        Role
        <span class="h-10 w-px overflow-hidden bg-slate-900/[0.06] dark:bg-white/10"><span class="scroll-cue block h-1/2 w-full bg-sky-300/70"></span></span>
    </a>
</section>
