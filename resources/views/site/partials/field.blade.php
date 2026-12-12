<section id="campo" class="relative overflow-hidden py-28 sm:py-36">
    <div class="pointer-events-none absolute -right-40 top-20 -z-10 h-[38rem] w-[38rem] rounded-full bg-indigo-600/10 blur-3xl" aria-hidden="true"></div>

    <div class="site-container grid items-center gap-20 lg:grid-cols-2">
        <div>
            <div data-reveal>
                <p class="eyebrow">Serviços de campo</p>
                <h2 class="section-title mt-6">Sua operação de campo, <span class="font-serif-accent text-gradient-ai">no bolso da equipe.</span></h2>
                <p class="section-lead">Dois aplicativos conectados ao mesmo ERP: um para quem executa, outro para quem coordena. E um portal para o seu cliente acompanhar tudo.</p>
            </div>

            <div class="mt-12 grid gap-5 sm:grid-cols-2">
                <div data-reveal class="glass rounded-2xl p-6">
                    <p class="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">@include('site.partials.icon', ['name' => 'smartphone', 'class' => 'h-4 w-4 text-sky-300']) App do técnico</p>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-400">
                        @foreach (['Agenda de visitas do dia', 'Check-in por localização', 'Formulários e checklists', 'Fotos e assinatura do cliente', 'Despesas e pendências'] as $item)
                            <li class="flex gap-2"><span class="mt-0.5 text-sky-600 dark:text-sky-300">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4', 'stroke' => 2.2])</span>{{ $item }}</li>
                        @endforeach
                    </ul>
                </div>
                <div data-reveal style="--delay: 90ms" class="glass rounded-2xl p-6">
                    <p class="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">@include('site.partials.icon', ['name' => 'map-pin', 'class' => 'h-4 w-4 text-sky-300']) App do gestor</p>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-400">
                        @foreach (['Despacho e redistribuição', 'Equipes e territórios', 'Roteirização das visitas', 'Painel de controle ao vivo', 'Indicadores de SLA'] as $item)
                            <li class="flex gap-2"><span class="mt-0.5 text-sky-600 dark:text-sky-300">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4', 'stroke' => 2.2])</span>{{ $item }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <p data-reveal class="mt-6 flex items-start gap-3 text-sm text-slate-600 dark:text-slate-400">
                <span class="mt-0.5 text-violet-600 dark:text-violet-300">@include('site.partials.icon', ['name' => 'eye', 'class' => 'h-4 w-4'])</span>
                Portal do cliente com acompanhamento do atendimento, abertura de solicitações e avaliação após a visita.
            </p>
        </div>

        {{-- Mockup do aplicativo --}}
        <div data-reveal style="--delay: 120ms" class="dark relative mx-auto w-full max-w-sm" aria-hidden="true">
            <div class="orbit-glow absolute -inset-10 rounded-full opacity-40 blur-2xl"></div>
            <div class="relative rounded-[2.8rem] border border-slate-900/10 dark:border-white/15 bg-gradient-to-b from-slate-800 to-slate-900 p-2.5 shadow-[0_50px_100px_-30px_rgba(0,0,0,0.9)]">
                <div class="overflow-hidden rounded-[2.3rem] bg-[#070d1f]">
                    <div class="flex items-center justify-between px-6 pb-2 pt-4 text-[11px] font-semibold text-slate-700 dark:text-slate-300">
                        <span>08:42</span>
                        <span class="h-5 w-20 rounded-full bg-black"></span>
                        <span>5G</span>
                    </div>
                    <div class="px-5 pb-6">
                        <p class="text-xs text-slate-500">Bom dia, Rafael</p>
                        <p class="text-lg font-semibold text-slate-900 dark:text-white">4 visitas hoje</p>

                        <div class="mt-4 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-700 p-4 text-white shadow-lg shadow-blue-900/40">
                            <div class="flex items-center justify-between text-[11px] text-blue-100/80">
                                <span>OS-3391 · Em deslocamento</span>
                                <span class="live-dot !h-1.5 !w-1.5"></span>
                            </div>
                            <p class="mt-2 font-semibold">Manutenção preventiva PMOC</p>
                            <p class="text-xs text-blue-100/80">Clínica Vida Plena · 2,4 km</p>
                            <div class="mt-4 flex gap-2">
                                <span class="flex-1 rounded-xl bg-white py-2 text-center text-xs font-bold text-blue-700">Fazer check-in</span>
                                <span class="rounded-xl bg-slate-900/[0.06] dark:bg-white/15 px-3 py-2 text-xs font-semibold">Rota</span>
                            </div>
                        </div>

                        @foreach ([['10:30', 'Instalação split 24k BTUs', 'Residencial Aurora'], ['13:15', 'Vistoria de devolução', 'Construtora Horizonte'], ['16:00', 'Troca de compressor', 'Mercado Bom Preço']] as [$time, $title, $where])
                            <div class="mt-3 flex items-center gap-3 rounded-2xl border border-slate-900/10 dark:border-white/[0.06] bg-slate-900/[0.04] dark:bg-white/[0.03] p-3">
                                <span class="font-mono-ui text-[11px] text-sky-600 dark:text-sky-300">{{ $time }}</span>
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $title }}</p>
                                    <p class="truncate text-[11px] text-slate-500">{{ $where }}</p>
                                </div>
                            </div>
                        @endforeach

                        <div class="mt-4 flex items-center gap-2 rounded-2xl border border-sky-400/20 bg-sky-400/[0.06] p-3 text-[11px] text-sky-800 dark:text-sky-100">
                            @include('site.partials.icon', ['name' => 'sparkles', 'class' => 'h-3.5 w-3.5 text-sky-300'])
                            Rota otimizada: 18 min a menos hoje
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
