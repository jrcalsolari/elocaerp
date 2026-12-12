@php
    $faqs = [
        ['O que é um ERP agêntico?', 'É um ERP em que a inteligência artificial não fica só respondendo perguntas: agentes especializados entendem o contexto de cada tela, consultam os dados reais da empresa e executam tarefas — sempre com a sua aprovação antes de qualquer alteração.'],
        ['A IA pode alterar meus dados sem eu saber?', 'Não. Toda ação que muda dados é apresentada na tela como uma proposta e só é executada depois que alguém com permissão aprova. Tudo fica registrado no histórico.'],
        ['Preciso implantar todos os módulos de uma vez?', 'Não. Os módulos são ativados por empresa. Você pode começar pelo comercial e financeiro, por exemplo, e ligar fiscal, campo ou PDV quando fizer sentido.'],
        ['Como acesso o sistema da minha empresa?', 'Cada empresa tem um endereço próprio, no formato suaempresa.'.$tenantDomainSuffix.'. Use o botão “Entrar” no topo desta página e informe o identificador da sua empresa.'],
        ['O Gestão Hub emite nota fiscal?', 'Sim: NF-e, NFS-e, NFC-e e fatura de locação, com simulador de impostos e entrada ágil de notas de compra.'],
        ['Existe aplicativo para a equipe de campo?', 'Sim. Há um aplicativo para técnicos e outro para gestores, ambos conectados em tempo real ao ERP, além de um portal para o cliente final acompanhar o atendimento.'],
    ];
@endphp
<section id="faq" class="relative py-28 sm:py-36">
    <div class="site-container grid gap-16 lg:grid-cols-[0.7fr_1.3fr]">
        <div data-reveal>
            <p class="eyebrow">Perguntas frequentes</p>
            <h2 class="section-title mt-6 !text-4xl lg:!text-5xl">Ficou <span class="font-serif-accent text-gradient-ai">alguma dúvida?</span></h2>
            <p class="section-lead">Se a sua não estiver aqui, fale com a gente — respondemos rápido.</p>
            <a href="#contato" class="btn-ghost mt-8">Falar com um especialista</a>
        </div>
        <div class="divide-y divide-slate-900/10 dark:divide-white/[0.07] border-y border-slate-900/10 dark:border-white/[0.07]">
            @foreach ($faqs as $index => [$question, $answer])
                <details data-reveal style="--delay: {{ $index * 50 }}ms" class="faq-item group rounded-2xl px-2 transition-colors">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-6 px-3 py-6 text-left text-lg font-medium text-slate-900 dark:text-white">
                        {{ $question }}
                        <span class="faq-icon flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-slate-900/10 dark:border-white/10 text-slate-700 dark:text-slate-300 transition-transform duration-300">
                            @include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])
                        </span>
                    </summary>
                    <p class="px-3 pb-6 pr-14 leading-relaxed text-slate-600 dark:text-slate-400">{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
