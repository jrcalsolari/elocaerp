<section id="agentes" class="dark band-dark relative overflow-hidden py-28 sm:py-36">
    <div class="pointer-events-none absolute inset-0 hero-grid opacity-60" aria-hidden="true"></div>
    <div class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_60%_40%_at_50%_0%,rgba(56,189,248,0.10),transparent)]" aria-hidden="true"></div>

    <div class="site-container relative">
        <div class="mx-auto max-w-3xl text-center" data-reveal>
            <p class="eyebrow">Agentes de IA</p>
            <h2 class="section-title mt-6">Um agente especialista <span class="font-serif-accent text-gradient-ai">em cada tela.</span></h2>
            <p class="section-lead mx-auto">Não é um chat genérico colado no canto. Cada módulo tem um copiloto que conhece a tela onde você está, o registro selecionado e as ações permitidas para o seu perfil.</p>
        </div>

        <div class="mt-20 grid gap-5 lg:grid-cols-6">
            {{-- Copiloto contextual --}}
            <article data-reveal data-spotlight class="spotlight glass hairline-top rounded-3xl p-8 lg:col-span-4">
                <span class="icon-tile">@include('site.partials.icon', ['name' => 'bot'])</span>
                <h3 class="mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">Copiloto contextual</h3>
                <p class="mt-3 max-w-lg text-slate-600 dark:text-slate-400">Parceiros, produtos, títulos, fluxo de caixa, fiscal, filiais, cockpit. O agente chega sabendo o que você está vendo — e responde com os dados da sua empresa, não com respostas de manual.</p>
                <div class="mt-8 flex flex-wrap gap-2">
                    @foreach (['Parceiros', 'Produtos', 'Contas a receber', 'Contas a pagar', 'Fluxo de caixa', 'Fiscal', 'Plano de contas', 'Filiais', 'Cockpit', 'Automação'] as $agent)
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-900/10 dark:border-white/10 bg-slate-900/[0.04] dark:bg-white/[0.03] px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-sky-400"></span>{{ $agent }}
                        </span>
                    @endforeach
                </div>
            </article>

            {{-- Aprovação humana --}}
            <article data-reveal data-spotlight style="--delay: 80ms" class="spotlight glass hairline-top rounded-3xl p-8 lg:col-span-2">
                <span class="icon-tile">@include('site.partials.icon', ['name' => 'shield-check'])</span>
                <h3 class="mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">Você no controle</h3>
                <p class="mt-3 text-slate-600 dark:text-slate-400">Nenhuma alteração silenciosa. Toda ação que muda dados passa por confirmação na tela.</p>
                <div class="mt-8 flex items-center justify-between rounded-2xl border border-slate-900/10 dark:border-white/10 bg-slate-50 dark:bg-black/20 p-3 pl-4">
                    <span class="text-xs text-slate-700 dark:text-slate-300">Cancelar título #8812?</span>
                    <span class="flex gap-1.5">
                        <span class="rounded-full border border-slate-900/10 dark:border-white/10 px-2.5 py-1 text-[11px] font-semibold text-slate-600 dark:text-slate-400">Não</span>
                        <span class="rounded-full bg-emerald-400 px-2.5 py-1 text-[11px] font-bold text-emerald-950">Aprovar</span>
                    </span>
                </div>
            </article>

            {{-- Conhece o negócio --}}
            <article data-reveal data-spotlight class="spotlight glass hairline-top rounded-3xl p-8 lg:col-span-2">
                <span class="icon-tile">@include('site.partials.icon', ['name' => 'users'])</span>
                <h3 class="mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">Conhece o seu negócio</h3>
                <p class="mt-3 text-slate-600 dark:text-slate-400">Os agentes entendem como clientes, contratos, estoque e financeiro se conectam na sua empresa — e respondem com base nos seus dados reais.</p>
                <div class="mt-8 flex flex-wrap items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                    @foreach (['Cliente', 'Contratos', 'Faturas', 'Recebimentos'] as $index => $step)
                        @if ($index > 0)
                            <span class="text-sky-600 dark:text-sky-300">@include('site.partials.icon', ['name' => 'arrow-right', 'class' => 'h-3.5 w-3.5'])</span>
                        @endif
                        <span class="rounded-full border border-slate-900/10 dark:border-white/10 bg-slate-900/[0.04] dark:bg-white/[0.03] px-3 py-1.5">{{ $step }}</span>
                    @endforeach
                </div>
            </article>

            {{-- Construtor --}}
            <article data-reveal data-spotlight style="--delay: 80ms" class="spotlight glass hairline-top rounded-3xl p-8 lg:col-span-4">
                <div class="grid gap-8 md:grid-cols-[1fr_1.1fr] md:items-center">
                    <div>
                        <span class="icon-tile">@include('site.partials.icon', ['name' => 'layout'])</span>
                        <h3 class="mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">Construtor de telas</h3>
                        <p class="mt-3 text-slate-600 dark:text-slate-400">Descreva o relatório ou painel que você precisa. A IA monta a tela com os dados da sua empresa e você publica direto no menu.</p>
                    </div>
                    <div class="rounded-2xl border border-slate-900/10 dark:border-white/10 bg-slate-50 dark:bg-black/25 p-4">
                        <div class="flex items-center gap-2 rounded-xl border border-sky-400/25 bg-sky-400/[0.06] px-3 py-2.5 text-xs text-sky-800 dark:text-sky-100">
                            @include('site.partials.icon', ['name' => 'sparkles', 'class' => 'h-3.5 w-3.5 text-sky-300'])
                            Painel de ocupação da frota por filial, últimos 90 dias
                        </div>
                        <div class="mt-4 grid grid-cols-3 gap-2">
                            @foreach ([['82%', 'Matriz'], ['67%', 'Campinas'], ['74%', 'Santos']] as [$value, $label])
                                <div class="rounded-lg border border-slate-900/10 dark:border-white/[0.06] bg-slate-900/[0.04] dark:bg-white/[0.03] p-2.5">
                                    <p class="text-[10px] text-slate-500">{{ $label }}</p>
                                    <p class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-white">{{ $value }}</p>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3 flex h-16 items-end gap-1.5" aria-hidden="true">
                            @foreach ([40, 55, 48, 62, 58, 70, 66, 78, 72, 84, 80, 88] as $bar)
                                <span class="flex-1 rounded-t bg-gradient-to-t from-blue-600/40 to-sky-400/80" style="height: {{ $bar }}%"></span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </article>

            {{-- Automação --}}
            <article data-reveal data-spotlight class="spotlight glass hairline-top rounded-3xl p-8 lg:col-span-3">
                <span class="icon-tile">@include('site.partials.icon', ['name' => 'workflow'])</span>
                <h3 class="mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">Automação agêntica</h3>
                <p class="mt-3 text-slate-600 dark:text-slate-400">Fluxos com gatilhos, filtros e agentes que delegam tarefas entre si: cobrança, follow-up de orçamentos, alertas de estoque, resumos diários por e-mail.</p>
                <svg viewBox="0 0 360 70" class="mt-8 w-full" aria-hidden="true">
                    <path d="M58 35 H150 M210 35 H302" stroke="rgb(125 211 252 / 0.6)" stroke-width="1.5" fill="none" class="flow-line"/>
                    @foreach ([[8, 'Gatilho'], [155, 'Agente'], [302, 'Ação']] as [$x, $label])
                        <rect x="{{ $x }}" y="17" width="{{ $x === 155 ? 55 : 50 }}" height="36" rx="10" fill="rgb(255 255 255 / 0.04)" stroke="rgb(255 255 255 / 0.14)"/>
                        <text x="{{ $x + ($x === 155 ? 27.5 : 25) }}" y="39" text-anchor="middle" font-size="10" fill="#cbd5e1" font-family="Inter Tight, sans-serif">{{ $label }}</text>
                    @endforeach
                </svg>
            </article>

            {{-- Voz --}}
            <article data-reveal data-spotlight style="--delay: 80ms" class="spotlight glass hairline-top rounded-3xl p-8 lg:col-span-3">
                <span class="icon-tile">@include('site.partials.icon', ['name' => 'mic'])</span>
                <h3 class="mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">Cockpit por voz</h3>
                <p class="mt-3 text-slate-600 dark:text-slate-400">Converse com o cockpit da sua empresa: pergunte o faturamento do mês, peça a lista de devoluções atrasadas, acompanhe tudo em tempo real.</p>
                <div class="mt-8 flex h-12 items-center gap-1" aria-hidden="true">
                    @foreach (range(1, 42) as $i)
                        <span class="wave-bar h-full" style="animation-delay: -{{ ($i * 137) % 1200 }}ms; opacity: {{ 0.35 + (($i * 31) % 60) / 100 }}"></span>
                    @endforeach
                </div>
            </article>
        </div>

        {{-- Como funciona --}}
        <div class="mt-28">
            <h3 data-reveal class="text-center text-sm font-semibold uppercase tracking-[0.22em] text-slate-500">Como um agente trabalha</h3>
            <div class="relative mt-12">
            <div class="pointer-events-none absolute left-0 right-0 top-6 hidden h-px bg-gradient-to-r from-transparent via-sky-400/40 to-transparent md:block" aria-hidden="true"></div>
            <ol class="relative grid gap-10 md:grid-cols-4 md:gap-6">
                @foreach ([
                    ['message', 'Você pede', 'Em linguagem natural, na tela em que está — ou por voz no cockpit.'],
                    ['eye', 'Ele entende', 'Considera a tela em que você está e os dados envolvidos antes de agir.'],
                    ['sparkles', 'Ele propõe', 'Monta a consulta ou a ação e mostra exatamente o que vai mudar.'],
                    ['shield-check', 'Você aprova', 'Com um clique. A execução é registrada e notificada em tempo real.'],
                ] as $index => [$icon, $title, $text])
                    <li data-reveal style="--delay: {{ $index * 100 }}ms" class="relative text-center">
                        <span class="relative mx-auto flex h-12 w-12 items-center justify-center rounded-full border border-sky-400/30 bg-white dark:bg-[#06102a] text-sky-700 dark:text-sky-200 shadow-[0_0_30px_-6px_rgba(56,189,248,0.6)]">
                            @include('site.partials.icon', ['name' => $icon])
                        </span>
                        <p class="font-mono-ui mt-5 text-[11px] text-sky-600 dark:text-sky-300/70">0{{ $index + 1 }}</p>
                        <p class="mt-1 text-lg font-semibold text-slate-900 dark:text-white">{{ $title }}</p>
                        <p class="mx-auto mt-2 max-w-[16rem] text-sm text-slate-600 dark:text-slate-400">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
            </div>
        </div>
    </div>
</section>
