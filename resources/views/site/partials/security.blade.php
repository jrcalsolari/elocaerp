@php
    $pillars = [
        ['database', 'Dados isolados por empresa', 'As informações da sua empresa ficam totalmente separadas das de qualquer outro cliente.'],
        ['key', 'Permissões sob medida', 'Perfis de acesso definem quem vê e quem faz o quê — e os agentes de IA respeitam exatamente as mesmas regras.'],
        ['lock', 'Autenticação em dois fatores', 'Verificação em duas etapas por aplicativo autenticador ou e-mail, conforme a política da sua empresa.'],
        ['history', 'Histórico completo', 'Quem fez, o quê e quando — inclusive as ações executadas pelos agentes após sua aprovação.'],
        ['undo', 'Nada se perde', 'Operações com efeito financeiro são canceladas e estornadas, nunca apagadas.'],
        ['zap', 'Tempo real', 'Listas, cockpit e notificações atualizam sozinhos quando alguém da equipe muda algo.'],
    ];
@endphp
<section id="seguranca" class="relative py-28 sm:py-36">
    <div class="site-container">
        <div class="glass relative overflow-hidden rounded-[2rem] px-6 py-16 sm:px-12 lg:px-16">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_50%_60%_at_100%_0%,rgba(99,102,241,0.18),transparent)]" aria-hidden="true"></div>
            <div class="relative grid gap-14 lg:grid-cols-[0.8fr_1.2fr]">
                <div data-reveal>
                    <p class="eyebrow">Segurança</p>
                    <h2 class="section-title mt-6 !text-4xl lg:!text-5xl">IA poderosa exige <span class="font-serif-accent text-gradient-ai">fundação sólida.</span></h2>
                    <p class="section-lead">Dados protegidos, acesso controlado e histórico de tudo o que acontece — a base que permite confiar trabalho de verdade aos agentes.</p>
                </div>
                <div class="grid gap-x-10 gap-y-10 sm:grid-cols-2">
                    @foreach ($pillars as $index => [$icon, $title, $text])
                        <div data-reveal style="--delay: {{ ($index % 2) * 90 }}ms">
                            <span class="text-sky-600 dark:text-sky-300">@include('site.partials.icon', ['name' => $icon, 'class' => 'h-6 w-6'])</span>
                            <h3 class="mt-4 font-semibold text-slate-900 dark:text-white">{{ $title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>
