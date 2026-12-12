@extends('site.layouts.marketing')

@section('title', 'Política de Privacidade — Gestão Hub')
@section('description', 'Como o Gestão Hub coleta, utiliza, protege e trata dados pessoais, em conformidade com a Lei Geral de Proteção de Dados (LGPD).')

@php
    $sections = [
        ['quem-somos', 'Quem somos'],
        ['escopo', 'A quem se aplica'],
        ['dados-coletados', 'Dados que coletamos'],
        ['finalidades', 'Para que usamos os dados'],
        ['bases-legais', 'Bases legais'],
        ['inteligencia-artificial', 'Inteligência artificial'],
        ['compartilhamento', 'Compartilhamento'],
        ['cookies', 'Cookies'],
        ['seguranca', 'Segurança'],
        ['retencao', 'Por quanto tempo guardamos'],
        ['direitos', 'Seus direitos'],
        ['transferencia', 'Transferência internacional'],
        ['menores', 'Crianças e adolescentes'],
        ['alteracoes', 'Alterações desta política'],
        ['contato', 'Fale conosco'],
    ];
@endphp

@section('content')
    @include('site.partials.nav')

    <main id="conteudo" class="relative">
        <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[28rem] bg-[radial-gradient(ellipse_70%_60%_at_50%_0%,#dbe8ff,transparent)] dark:bg-[radial-gradient(ellipse_70%_60%_at_50%_0%,#0b1a3d,transparent)]" aria-hidden="true"></div>

        <header class="site-container pb-12 pt-36 sm:pt-44">
            <p class="eyebrow">Privacidade</p>
            <h1 class="section-title mt-6">Política de <span class="font-serif-accent text-gradient-ai">Privacidade</span></h1>
            <p class="section-lead">Transparência sobre como o Gestão Hub trata dados pessoais, em conformidade com a Lei Geral de Proteção de Dados Pessoais (Lei nº 13.709/2018 — LGPD).</p>
            <p class="mt-6 text-sm text-slate-500">Última atualização: 4 de dezembro de 2026</p>
        </header>

        <div class="site-container grid gap-14 pb-28 lg:grid-cols-[16rem_1fr]">
            <nav aria-label="Seções da política" class="hidden lg:block">
                <ol class="sticky top-28 space-y-1 border-l border-slate-900/10 text-sm dark:border-white/10">
                    @foreach ($sections as $index => [$anchor, $label])
                        <li>
                            <a href="#{{ $anchor }}" class="-ml-px block border-l border-transparent py-1.5 pl-4 text-slate-500 transition hover:border-sky-500 hover:text-slate-900 dark:hover:text-white">{{ $index + 1 }}. {{ $label }}</a>
                        </li>
                    @endforeach
                </ol>
            </nav>

            <article class="privacy-prose max-w-3xl">
                <section id="quem-somos">
                    <h2>1. Quem somos</h2>
                    <p>O <strong>Gestão Hub</strong> é uma plataforma de gestão empresarial (ERP) com agentes de inteligência artificial, oferecida a empresas que alugam, vendem e prestam serviços. Nesta política, “Gestão Hub”, “nós” e “nosso” referem-se ao Gestão Hub; “você” refere-se a quem visita este site ou utiliza a plataforma.</p>
                </section>

                <section id="escopo">
                    <h2>2. A quem se aplica</h2>
                    <p>Esta política se aplica:</p>
                    <ul>
                        <li>aos <strong>visitantes do site institucional</strong>, inclusive quem preenche o formulário de contato;</li>
                        <li>aos <strong>usuários da plataforma</strong>, ou seja, pessoas que acessam o Gestão Hub em nome de uma empresa cliente.</li>
                    </ul>
                    <p>Os dados que as empresas clientes cadastram na plataforma sobre os próprios clientes, fornecedores, colaboradores e parceiros pertencem a essas empresas. Em relação a esses dados, a empresa cliente atua como <strong>controladora</strong> e o Gestão Hub como <strong>operador</strong>, tratando-os apenas conforme as instruções da empresa e para prestar o serviço contratado. Pedidos de titulares sobre esses dados devem ser dirigidos, preferencialmente, à empresa responsável pelo cadastro.</p>
                </section>

                <section id="dados-coletados">
                    <h2>3. Dados que coletamos</h2>
                    <h3>Informados por você</h3>
                    <ul>
                        <li><strong>Formulário de contato:</strong> nome, e-mail, telefone, empresa, segmento de atuação e a mensagem enviada.</li>
                        <li><strong>Conta de usuário na plataforma:</strong> nome, e-mail, senha (armazenada de forma protegida) e preferências de uso.</li>
                    </ul>
                    <h3>Coletados automaticamente</h3>
                    <ul>
                        <li>endereço IP, data e hora de acesso, tipo de navegador e dispositivo;</li>
                        <li>registros de atividade na plataforma (quem realizou cada ação e quando), necessários para segurança e histórico das operações;</li>
                        <li>localização do dispositivo, <strong>somente</strong> nos aplicativos de serviços de campo e quando a empresa cliente utiliza recursos como check-in em visitas, mediante permissão no aparelho.</li>
                    </ul>
                </section>

                <section id="finalidades">
                    <h2>4. Para que usamos os dados</h2>
                    <ul>
                        <li>responder a pedidos de contato e agendar demonstrações;</li>
                        <li>prestar, manter e melhorar a plataforma e seus recursos;</li>
                        <li>autenticar usuários e proteger as contas contra acessos indevidos;</li>
                        <li>executar as solicitações feitas aos agentes de inteligência artificial;</li>
                        <li>enviar comunicações operacionais, como avisos de segurança e notificações do sistema;</li>
                        <li>cumprir obrigações legais, regulatórias e fiscais;</li>
                        <li>exercer direitos em processos administrativos, judiciais ou arbitrais.</li>
                    </ul>
                    <p>Não vendemos dados pessoais.</p>
                </section>

                <section id="bases-legais">
                    <h2>5. Bases legais</h2>
                    <p>Tratamos dados pessoais com fundamento nas hipóteses previstas na LGPD, em especial: <strong>execução de contrato</strong> e procedimentos preliminares (como atender a um pedido de demonstração), <strong>cumprimento de obrigação legal ou regulatória</strong>, <strong>exercício regular de direitos</strong>, <strong>legítimo interesse</strong> (por exemplo, segurança da plataforma e prevenção a fraudes) e, quando necessário, <strong>consentimento</strong>, que pode ser revogado a qualquer momento.</p>
                </section>

                <section id="inteligencia-artificial">
                    <h2>6. Inteligência artificial</h2>
                    <p>Os agentes de IA do Gestão Hub atuam a pedido do usuário e dentro das permissões do seu perfil de acesso. Para responder a uma solicitação, as informações necessárias podem ser processadas por provedores de tecnologia de inteligência artificial contratados por nós, exclusivamente para gerar a resposta ou a ação solicitada.</p>
                    <ul>
                        <li>ações que alteram dados são apresentadas como proposta e só são executadas após aprovação de um usuário autorizado;</li>
                        <li>as ações executadas ficam registradas no histórico da empresa;</li>
                        <li>os agentes não tomam decisões automatizadas que produzam, por si só, efeitos jurídicos sobre pessoas sem participação humana.</li>
                    </ul>
                </section>

                <section id="compartilhamento">
                    <h2>7. Compartilhamento</h2>
                    <p>Podemos compartilhar dados pessoais apenas na medida necessária com:</p>
                    <ul>
                        <li><strong>fornecedores que viabilizam o serviço</strong>, como hospedagem, envio de e-mails, inteligência artificial e emissão de documentos fiscais, sob obrigações de confidencialidade e proteção de dados;</li>
                        <li><strong>órgãos públicos e autoridades</strong>, quando exigido por lei ou ordem judicial, inclusive autoridades fiscais na emissão de notas;</li>
                        <li><strong>a empresa cliente</strong> à qual o usuário está vinculado.</li>
                    </ul>
                </section>

                <section id="cookies">
                    <h2>8. Cookies e armazenamento local</h2>
                    <p>Utilizamos cookies e armazenamento local do navegador estritamente necessários ao funcionamento: manter a sessão do usuário conectada, proteger formulários contra envios fraudulentos e lembrar preferências, como o tema claro ou escuro e o endereço da sua empresa. Não utilizamos cookies de publicidade. Você pode apagar cookies nas configurações do navegador, mas alguns recursos podem deixar de funcionar.</p>
                </section>

                <section id="seguranca">
                    <h2>9. Segurança</h2>
                    <p>Adotamos medidas técnicas e administrativas para proteger os dados pessoais contra acessos não autorizados, perda, alteração ou divulgação indevida, como separação dos dados de cada empresa cliente, controle de acesso por perfil, verificação em duas etapas, comunicação criptografada e registro das operações. Nenhum sistema é totalmente imune a riscos; caso ocorra um incidente de segurança relevante, comunicaremos os afetados e a Autoridade Nacional de Proteção de Dados (ANPD), nos termos da lei.</p>
                </section>

                <section id="retencao">
                    <h2>10. Por quanto tempo guardamos</h2>
                    <p>Mantemos os dados pelo tempo necessário para cumprir as finalidades desta política: dados de contato, enquanto houver relacionamento comercial ou interesse na demonstração; dados da conta, enquanto ela estiver ativa; e, após esses períodos, pelo prazo exigido por obrigações legais, fiscais ou para o exercício de direitos. Encerrado o prazo, os dados são eliminados ou anonimizados.</p>
                </section>

                <section id="direitos">
                    <h2>11. Seus direitos</h2>
                    <p>Nos termos do art. 18 da LGPD, você pode solicitar:</p>
                    <ul>
                        <li>confirmação da existência de tratamento e acesso aos dados;</li>
                        <li>correção de dados incompletos, inexatos ou desatualizados;</li>
                        <li>anonimização, bloqueio ou eliminação de dados desnecessários, excessivos ou tratados em desconformidade com a lei;</li>
                        <li>portabilidade dos dados a outro fornecedor;</li>
                        <li>eliminação dos dados tratados com base no consentimento e informação sobre a possibilidade de não consentir;</li>
                        <li>informação sobre com quem os dados foram compartilhados;</li>
                        <li>revogação do consentimento e revisão de decisões tomadas unicamente com base em tratamento automatizado.</li>
                    </ul>
                    <p>Você também pode apresentar reclamação à Autoridade Nacional de Proteção de Dados (ANPD).</p>
                </section>

                <section id="transferencia">
                    <h2>12. Transferência internacional</h2>
                    <p>Alguns fornecedores, como serviços de hospedagem e de inteligência artificial, podem processar dados fora do Brasil. Nesses casos, a transferência ocorre de acordo com as hipóteses permitidas pela LGPD e com garantias adequadas de proteção.</p>
                </section>

                <section id="menores">
                    <h2>13. Crianças e adolescentes</h2>
                    <p>O Gestão Hub é destinado a empresas e não é direcionado a menores de 18 anos. Não coletamos intencionalmente dados de crianças e adolescentes por meio deste site.</p>
                </section>

                <section id="alteracoes">
                    <h2>14. Alterações desta política</h2>
                    <p>Esta política pode ser atualizada para refletir melhorias no serviço ou mudanças legais. A data da última atualização fica sempre indicada no início desta página; mudanças relevantes serão comunicadas pelos canais adequados.</p>
                </section>

                <section id="contato">
                    <h2>15. Fale conosco</h2>
                    <p>Para exercer seus direitos ou tirar dúvidas sobre esta política e sobre o tratamento de dados pessoais, fale com o encarregado pelo tratamento de dados do Gestão Hub
                        @if ($privacyEmail)
                            pelo e-mail <a href="mailto:{{ $privacyEmail }}">{{ $privacyEmail }}</a> ou
                        @endif
                        pelo <a href="{{ route('home') }}#contato">formulário de contato</a> deste site.</p>
                </section>
            </article>
        </div>
    </main>

    @include('site.partials.footer')
    @include('site.partials.tenant-dialog')
@endsection
