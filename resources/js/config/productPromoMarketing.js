import { IMPLANTER_AGENT_NAME } from '@/Pages/Platform/Activation/activationConstants';
import { publicAsset } from '@/utils/publicAsset';

/**
 * @typedef {object} PromoImpact
 * @property {string} icon — Font Awesome (sem prefixo `fa-`)
 * @property {string} value — destaque curto (ex.: "Minutos")
 * @property {string} label — o que o destaque significa para o negócio
 */

/**
 * @typedef {object} PromoHowStep
 * @property {string} icon
 * @property {string} title
 * @property {string} text
 */

/**
 * @typedef {object} ProductPromoMarketing
 * @property {string} key
 * @property {string} route
 * @property {string} imagePath
 * @property {'violet'|'fuchsia'|'sky'} accent — paleta da apresentação
 * @property {string} icon
 * @property {string} eyebrow
 * @property {string} headline
 * @property {string} tagline — promessa em uma frase (hero)
 * @property {string} pitch — resumo curto (também usado no popover do tour)
 * @property {{ before: string[], after: string[] }} contrast — antes × depois
 * @property {PromoImpact[]} impacts — 3 impactos de negócio
 * @property {string[]} audiences — quem ganha com isso
 * @property {PromoHowStep[]} howItWorks — 4 passos
 * @property {{ title: string, items: string[] }} examples — pedidos/cenários reais
 * @property {string[]} trust — garantias de controle e segurança
 * @property {string} ctaLabel
 * @property {string} [tourCtaLabel]
 * @property {string} diagramKey — fluxograma usado nos tours guiados
 * @property {string} [diagramKeySecondary]
 * @property {number} [estimatedTourMinutes]
 */

/** @type {Record<string, ProductPromoMarketing>} */
export const PRODUCT_PROMO_MARKETING = {
    construtor: {
        key: 'construtor',
        route: 'construtor.index',
        imagePath: '/images/onboarding-promo/construtor.jpg',
        accent: 'violet',
        icon: 'wand-magic-sparkles',
        eyebrow: 'IA generativa · exclusivo Gestão Hub',
        headline: 'Construtor de telas',
        tagline: 'O relatório que você precisa, do jeito que você pediu — em minutos, sem programador.',
        pitch: 'Peça em português o relatório ou painel que falta — a IA monta com os dados reais da sua empresa e você publica no menu.',
        contrast: {
            before: [
                'Exportar para planilha e montar tudo à mão todo mês',
                'Esperar semanas (e pagar) por uma customização',
                'Cada pessoa com uma versão diferente do número',
            ],
            after: [
                'Descreva a tela em português e veja o resultado na hora',
                'Ajuste conversando: “agrupe por filial”, “mostre só este mês”',
                'Publique no menu: todos olham o mesmo dado, ao vivo',
            ],
        },
        impacts: [
            { icon: 'stopwatch', value: 'Minutos', label: 'da ideia à tela publicada, em vez de semanas de projeto' },
            { icon: 'database', value: 'Dados vivos', label: 'conectado ao ERP, sem copiar e colar nem planilha paralela' },
            { icon: 'shield-halved', value: 'Mesmas permissões', label: 'cada usuário só vê o que o perfil dele já permite' },
        ],
        audiences: ['Gestores', 'Financeiro', 'Comercial', 'Diretoria'],
        howItWorks: [
            { icon: 'comment-dots', title: 'Descreva', text: 'Diga o que quer ver, como falaria com um analista.' },
            { icon: 'microchip', title: 'A IA monta', text: 'Lê a estrutura dos seus dados e gera consultas e layout.' },
            { icon: 'sliders', title: 'Refine', text: 'Peça ajustes no chat e confira no preview antes de publicar.' },
            { icon: 'bullhorn', title: 'Publique', text: 'A tela entra no menu da empresa para quem você escolher.' },
        ],
        examples: {
            title: 'Experimente pedir',
            items: [
                'Painel de faturamento por mês com ticket médio e top 10 clientes',
                'Lista de equipamentos locados há mais de 90 dias, por cliente',
                'Contas a receber vencidas agrupadas por vendedor',
                'Comparativo de vendas desta semana × semana passada por filial',
            ],
        },
        trust: [
            'Rascunho fica só com você até clicar em publicar.',
            'Telas publicadas respeitam o perfil de acesso de cada usuário.',
        ],
        ctaLabel: 'Ver como funciona na prática',
        tourCtaLabel: 'Ver na tela real (~2 min)',
        diagramKey: 'construtor_flow',
        estimatedTourMinutes: 2,
    },
    agents: {
        key: 'agents',
        route: 'automation.agents.index',
        imagePath: '/images/onboarding-promo/agents.jpg',
        accent: 'fuchsia',
        icon: 'robot',
        eyebrow: 'Automação inteligente · 24/7',
        headline: 'Central de agentes',
        tagline: 'Uma equipe digital que vigia a operação o dia inteiro e age antes do problema virar prejuízo.',
        pitch: 'Agentes de IA observam o ERP, avisam e agem quando algo acontece — tudo registrado em auditoria.',
        contrast: {
            before: [
                'Título vence e ninguém cobra a tempo',
                'Locação acaba e o cliente só é lembrado depois',
                'Nota rejeitada fica parada até alguém perceber',
            ],
            after: [
                'O Cobrador entra em ação no dia certo e avisa a equipe',
                'Fim de locação vira alerta com antecedência, automático',
                'Rejeição de nota vira alerta para quem resolve',
            ],
        },
        impacts: [
            { icon: 'hand-holding-dollar', value: 'Menos inadimplência', label: 'cobrança e lembretes no tempo certo, sem depender de memória' },
            { icon: 'clock-rotate-left', value: 'Horas de volta', label: 'tarefas repetitivas de conferência rodam sozinhas, todo dia' },
            { icon: 'eye', value: 'Nada passa batido', label: 'atrasos, estoque baixo e pendências viram alerta na hora' },
        ],
        audiences: ['Financeiro', 'Operação', 'Fiscal', 'Atendimento', 'Estoque'],
        howItWorks: [
            { icon: 'bolt', title: 'Gatilho', text: 'Um evento, horário ou intervalo: “título venceu”, “todo dia às 8h”.' },
            { icon: 'user-tie', title: 'Cargo', text: 'O agente recebe uma missão e um nível de autonomia.' },
            { icon: 'diagram-project', title: 'Fluxo', text: 'Monte no canvas: condições, avisos e integrações.' },
            { icon: 'clipboard-check', title: 'Auditoria', text: 'Cada execução fica registrada: o que fez, por quê, quando.' },
        ],
        examples: {
            title: 'Agentes prontos no catálogo',
            items: [
                'Cobrador — acompanha títulos vencidos e cobra no tempo certo',
                'Locação perto do fim — avisa antes do contrato acabar',
                'Nota rejeitada — avisa quem precisa corrigir, na hora',
                'Resumo da manhã — o que precisa de atenção hoje',
            ],
        },
        trust: [
            'Você escolhe a autonomia: só apontar, corrigir o que faltou ou fazer o trabalho inteiro.',
            'Fluxo liga e desliga como um interruptor — comece observando.',
        ],
        ctaLabel: 'Conhecer a central',
        tourCtaLabel: 'Tour rápido na central (~3 min)',
        diagramKey: 'agents_flow',
        diagramKeySecondary: 'agents_map',
        estimatedTourMinutes: 3,
    },
    implanter: {
        key: 'implanter',
        route: 'platform.activation.index',
        imagePath: '/images/onboarding-promo/implanter.jpg',
        accent: 'sky',
        icon: 'rocket',
        eyebrow: 'Implantação acelerada por IA',
        headline: IMPLANTER_AGENT_NAME,
        tagline: 'Seu histórico de notas fiscais vira um ERP pronto para operar — sem digitar cadastro por cadastro.',
        pitch: 'Envie os XML das notas antigas; a IA sugere clientes, produtos e regras fiscais e você confirma antes de gravar.',
        contrast: {
            before: [
                'Semanas cadastrando clientes e produtos à mão',
                'Erros de NCM, CFOP e tributação herdados da planilha',
                'Começar no sistema novo “do zero”, sem histórico',
            ],
            after: [
                'Arraste o ZIP de XML e acompanhe a leitura em tempo real',
                'Cadastros e regras fiscais sugeridos a partir das notas reais',
                'Diagnóstico mostra o que falta antes de você operar',
            ],
        },
        impacts: [
            { icon: 'gauge-high', value: 'Implantação em dias', label: 'em vez de semanas de digitação e conferência' },
            { icon: 'file-circle-check', value: 'Menos erro fiscal', label: 'regras derivadas das notas que você já emitiu e recebeu' },
            { icon: 'user-check', value: 'Você no controle', label: 'nada entra no ERP sem a sua aprovação, item a item' },
        ],
        audiences: ['Implantação', 'Fiscal', 'Contabilidade', 'Cadastros'],
        howItWorks: [
            { icon: 'file-zipper', title: 'Envie', text: 'XML ou ZIP de NF-e e NFC-e emitidas e recebidas.' },
            { icon: 'magnifying-glass-chart', title: 'Análise', text: 'A IA interpreta, valida e cruza as notas.' },
            { icon: 'list-check', title: 'Aprove', text: 'Revise as propostas de cadastros e regras fiscais.' },
            { icon: 'flag-checkered', title: 'Opere', text: 'Checklist final confirma que a empresa está pronta.' },
        ],
        examples: {
            title: 'O que é proposto a partir das notas',
            items: [
                'Clientes e fornecedores com CNPJ, endereço e contato',
                'Produtos com NCM, unidade e vínculo com fornecedor',
                'Grupos tributários e naturezas de operação',
                'Formas de pagamento, depósitos e títulos em aberto',
            ],
        },
        trust: [
            'Tudo fica em “proposta” até você aprovar — nada é gravado sozinho.',
            'Diagnóstico aponta inconsistências fiscais antes de virarem problema.',
        ],
        ctaLabel: 'Descobrir o implantador',
        tourCtaLabel: 'Ver a tela passo a passo (~2 min)',
        diagramKey: 'implanter_flow',
        estimatedTourMinutes: 2,
    },
};

const ROUTE_TO_KEY = Object.fromEntries(
    Object.values(PRODUCT_PROMO_MARKETING).map((entry) => [entry.route, entry.key]),
);

export function marketingForRoute(routeName) {
    const key = ROUTE_TO_KEY[routeName];

    return key ? PRODUCT_PROMO_MARKETING[key] : null;
}

export function marketingImageUrl(entry) {
    if (!entry?.imagePath) {
        return '';
    }

    return publicAsset(entry.imagePath);
}
