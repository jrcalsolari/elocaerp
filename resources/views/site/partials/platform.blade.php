@php
    $comparison = [
        ['Consultas e relatórios', 'Você monta filtros, exporta e cruza planilhas.', 'Pergunte em português e receba a resposta com os dados ao vivo.'],
        ['Rotinas repetitivas', 'Dependem de alguém lembrar de fazer.', 'Agentes de automação executam fluxos em segundo plano.'],
        ['Telas e relatórios novos', 'Customização vira projeto, prazo e orçamento.', 'O Construtor gera o painel a partir de uma frase.'],
        ['Controle', 'Ou você faz tudo, ou ninguém faz.', 'O agente propõe, você aprova — e tudo fica auditado.'],
        ['Atendimento ao gestor', 'Menus e mais menus para chegar na informação.', 'Converse com o cockpit da empresa, inclusive por voz.'],
    ];
@endphp
<section id="plataforma" class="relative py-28 sm:py-36">
    <div class="site-container">
        <div class="grid gap-16 lg:grid-cols-[0.9fr_1.1fr] lg:items-end">
            <div data-reveal>
                <p class="eyebrow">A plataforma</p>
                <h2 class="section-title mt-6">De sistema de registro a <span class="font-serif-accent text-gradient-ai">sistema de ação.</span></h2>
            </div>
            <p data-reveal style="--delay: 120ms" class="section-lead lg:mb-2">
                ERPs tradicionais esperam você clicar. No Gestão Hub a inteligência artificial nasceu junto com o sistema: os agentes conhecem a sua operação — clientes, contratos, estoque, financeiro — e trabalham com os seus dados reais, sem adivinhar, sem inventar.
            </p>
        </div>

        <div data-reveal style="--delay: 160ms" class="glass mt-16 overflow-hidden rounded-3xl">
            <div class="grid grid-cols-[1fr] border-b border-slate-900/10 dark:border-white/[0.07] text-xs font-semibold uppercase tracking-[0.18em] sm:grid-cols-[0.8fr_1fr_1fr]">
                <div class="hidden px-6 py-4 text-slate-500 sm:block"></div>
                <div class="hidden px-6 py-4 text-slate-500 sm:block">ERP tradicional</div>
                <div class="flex items-center gap-2 bg-sky-400/[0.06] px-6 py-4 text-sky-700 dark:text-sky-200">
                    @include('site.partials.icon', ['name' => 'sparkles', 'class' => 'h-4 w-4'])
                    Gestão Hub · ERP Agêntico
                </div>
            </div>
            @foreach ($comparison as [$topic, $legacy, $agentic])
                <div class="grid border-b border-slate-900/10 dark:border-white/[0.05] last:border-0 sm:grid-cols-[0.8fr_1fr_1fr]">
                    <div class="px-6 pt-5 text-sm font-semibold text-slate-900 dark:text-white sm:py-5">{{ $topic }}</div>
                    <div class="flex items-start gap-3 px-6 py-2 text-sm text-slate-500 sm:py-5">
                        <span class="mt-0.5 text-slate-500 dark:text-slate-600">@include('site.partials.icon', ['name' => 'x', 'class' => 'h-4 w-4'])</span>
                        {{ $legacy }}
                    </div>
                    <div class="flex items-start gap-3 bg-sky-400/[0.04] px-6 pb-5 pt-2 text-sm text-slate-800 dark:text-slate-200 sm:py-5">
                        <span class="mt-0.5 text-sky-600 dark:text-sky-300">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4', 'stroke' => 2.2])</span>
                        {{ $agentic }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
