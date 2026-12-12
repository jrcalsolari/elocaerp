@php
    $modules = [
        ['file-signature', 'Locação & Contratos', 'Contratos, mapa de disponibilidade, medições, renovações e faturamento recorrente.'],
        ['shopping-bag', 'Comercial', 'Orçamentos, vendas, pedidos e cotações de compra, tabelas de preço e devoluções.'],
        ['truck', 'Logística', 'Reservas, expedição, retorno de locação e vistorias de entrada e saída.'],
        ['boxes', 'Estoque', 'Estoque para venda e para locação, vários depósitos, controle de patrimônio e etiquetas.'],
        ['wallet', 'Financeiro', 'Contas a receber e a pagar, boletos, conciliação bancária, fluxo de caixa e centros de custo.'],
        ['receipt', 'Fiscal', 'NF-e, NFS-e, NFC-e e fatura de locação, simulador de impostos e entrada ágil de notas de compra.'],
        ['map-pin', 'Serviços de campo', 'Ordens de serviço, despacho, roteirização, PMOC, recorrências e avaliação do cliente.'],
        ['scan', 'PDV', 'Frente de caixa integrada ao estoque e ao fiscal, com suporte a balança.'],
        ['users', 'Parceiros & CRM', 'Leads, clientes, fornecedores, transportadoras, representantes e colaboradores em um só cadastro.'],
        ['headset', 'Atendimento', 'Chamados com políticas de SLA, comentários e histórico completo.'],
        ['chart', 'Relatórios & Cockpit', 'Hub de relatórios, indicadores em tempo real e painéis gerados pelo Construtor.'],
        ['plug', 'Integrações', 'Conecte o Gestão Hub a outros sistemas e importe ou exporte dados com facilidade.'],
    ];
@endphp
<section id="modulos" class="relative py-28 sm:py-36">
    <div class="site-container">
        <div class="grid gap-10 lg:grid-cols-2 lg:items-end">
            <div data-reveal>
                <p class="eyebrow">Módulos</p>
                <h2 class="section-title mt-6">Um ERP completo. <span class="font-serif-accent text-gradient-ai">Integrado de ponta a ponta.</span></h2>
            </div>
            <p data-reveal style="--delay: 100ms" class="section-lead lg:mb-2">Do orçamento à nota fiscal, da reserva do equipamento à vistoria na devolução: um único cadastro, um único estoque, um único financeiro. Ative só o que sua empresa usa e cresça no seu ritmo.</p>
        </div>

        <div class="mt-16 grid gap-px overflow-hidden rounded-3xl border border-slate-900/10 dark:border-white/[0.07] bg-slate-900/[0.04] dark:bg-white/[0.07] sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($modules as $index => [$icon, $title, $text])
                <article data-reveal data-spotlight style="--delay: {{ ($index % 4) * 70 }}ms" class="spotlight group bg-white dark:bg-[#050a18] p-7 transition hover:bg-slate-50 dark:hover:bg-[#071027]">
                    <span class="icon-tile transition duration-500 group-hover:scale-110">@include('site.partials.icon', ['name' => $icon])</span>
                    <h3 class="mt-6 text-lg font-semibold tracking-tight text-slate-900 dark:text-white">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $text }}</p>
                </article>
            @endforeach
        </div>
    </div>
</section>
