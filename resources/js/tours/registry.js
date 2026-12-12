import { routeTabMeta } from '@/config/routeTabs';
import { partnerRoles } from '@/config/partnerRoles';
import {
    resolveRequiredFieldEntityFromRoute,
    resolveRequiredFieldTourContext,
    resolveTourKey,
    resolveTourMeta,
} from '@/tours/context';
import { buildRequiredFieldsTour } from '@/tours/buildRequiredFieldsTour';
import { FORM_EXTRAS, LIST_EXTRAS, SHOW_EXTRAS } from '@/tours/moduleExtras';
import { activationTour } from '@/tours/activationTour';
import { automationAgentsTour } from '@/tours/automationAgentsTour';
import { construtorTour } from '@/tours/construtorTour';
import {
    cockpitTour,
    confirmTour,
    formModalTour,
    listTour,
    lookupTour,
    screenOnlyTour,
    showModalTour,
} from '@/tours/templates/index';
import { TOUR, tourTarget } from '@/tours/selectors';

const PARTNER_INTROS = Object.fromEntries(
    partnerRoles.map((role) => [
        role.indexRoute,
        `Cadastro de ${role.labelSingular.toLowerCase()}s: parceiros com papel ${role.labelSingular.toLowerCase()} no ERP.`,
    ]),
);

const SCREEN_TOURS = {
    'cockpit.index': () => cockpitTour(),
    dashboard: () => cockpitTour(),
    'fiscal.simulator.index': () => screenOnlyTour({
        intro: 'Simule impostos e compare cenários antes de parametrizar tributações.',
        anchors: [
            { selector: TOUR.screen, title: 'Formulário', description: 'Informe produto, UF e valores para ver o cálculo simulado.' },
        ],
    }),
    'platform.pdv.index': () => screenOnlyTour({
        intro: 'Ponto de venda: escolha o caixa e inicie vendas rápidas.',
    }),
    'settings.product-labels.studio': () => screenOnlyTour({
        intro: 'Designer visual de etiquetas de produto para impressão.',
    }),
    'settings.print-layouts.studio': () => screenOnlyTour({
        intro: 'Monte layouts de impressão com blocos arrastáveis.',
    }),
    'construtor.index': () => construtorTour(),
    'construtor.studio.show': () => screenOnlyTour({
        intro: 'Construtor de telas: crie telas e fluxos personalizados.',
    }),
    'platform.activation.index': () => activationTour(),
    'availability.calendar': () => screenOnlyTour({
        intro: 'Calendário de disponibilidade da frota e reservas.',
    }),
    'financial.cash-flow.index': () => screenOnlyTour({
        intro: 'Acompanhe saldos, entradas, saídas e a projeção dos próximos 30 dias.',
        anchors: [
            { selector: TOUR.table, title: 'Movimentações', description: 'Lançamentos realizados no mês, com saldo acumulado.' },
        ],
    }),
    'financial.reports.dre': () => screenOnlyTour({
        intro: 'Demonstrativo de resultados gerencial por período.',
    }),
    'platform.report-hub.index': () => screenOnlyTour({
        intro: 'Central de relatórios com exportação e filtros salvos.',
    }),
    'platform.bank-reconciliation.index': () => screenOnlyTour({
        intro: 'Concilie extratos bancários com títulos do financeiro.',
    }),
    'profile.edit': () => screenOnlyTour({
        intro: 'Atualize seus dados de acesso e preferências pessoais.',
    }),
    'profile.api-tokens.index': () => screenOnlyTour({
        intro: 'Gerencie tokens para integrações via API.',
    }),
    'password.confirm': () => screenOnlyTour({
        intro: 'Confirme sua senha para acessar tokens e outras áreas protegidas.',
    }),
    'automation.agents.index': () => automationAgentsTour(),
};

const LIST_EXTRAS_MERGED = {
    ...LIST_EXTRAS,
    'partners.clients.index': [
        {
            element: tourTarget('[data-tour="tour-ai-assistant"]'),
            popover: {
                title: 'Assistente IA',
                description: 'Peça ajuda para filtrar, localizar ou abrir clientes por linguagem natural.',
                side: 'left',
                align: 'center',
            },
        },
    ],
    'financial.titles.receivable': [
        {
            element: tourTarget(TOUR.summaryCards),
            popover: {
                title: 'Cards de resumo',
                description: 'Totais em aberto, vencidos e recebidos na página atual.',
                side: 'bottom',
                align: 'start',
            },
        },
    ],
    'financial.titles.payable': [
        {
            element: tourTarget(TOUR.summaryCards),
            popover: {
                title: 'Cards de resumo',
                description: 'Totais a pagar, vencidos e quitados na página atual.',
                side: 'bottom',
                align: 'start',
            },
        },
    ],
};

function mergeFormExtras(steps, extras = []) {
    if (!extras.length) {
        return steps;
    }

    const done = steps.at(-1);
    const actions = steps.length > 1 ? steps.at(-2) : null;
    const body = actions ? steps.slice(0, -2) : steps.slice(0, -1);

    return [...body, ...extras, ...(actions ? [actions, done] : [done])];
}

function commercialFormIntro(meta) {
    return `Documento comercial: preencha parceiro, itens e condições. Campos obrigatórios dependem da configuração do tenant.`;
}

function operationalFormIntro(meta) {
    return `Registre ou altere ${meta.entity}. Campos obrigatórios seguem a configuração do tenant.`;
}

function defaultListIntro(routeName, meta) {
    if (PARTNER_INTROS[routeName]) {
        return PARTNER_INTROS[routeName];
    }

    return `Listagem de ${meta.entityPlural}: consulte, filtre e abra registros sem sair desta aba.`;
}

function defaultFormIntro(routeName, meta) {
    if (routeName?.startsWith('partners.')) {
        return `Preencha os dados do ${meta.entity}. Campos obrigatórios dependem do tipo de pessoa.`;
    }

    if (routeName?.startsWith('commercial.') || routeName?.startsWith('operation.sales.')
        || routeName?.startsWith('operation.purchases.') || routeName?.startsWith('operation.purchase-quotes.')
        || routeName?.startsWith('operation.service-orders.') || routeName?.startsWith('operation.returns.')) {
        return commercialFormIntro(meta);
    }

    if (routeName?.startsWith('operation.shipments.') || routeName?.startsWith('operation.rental-returns.')
        || routeName?.startsWith('operation.inspections.') || routeName?.startsWith('operation.tickets.')) {
        return operationalFormIntro(meta);
    }

    return `Cadastre ou altere o ${meta.entity}. Salve para persistir no sistema.`;
}

function defaultShowIntro(meta) {
    return `Visualize o ${meta.entity} completo, histórico e ações disponíveis.`;
}

function buildSteps(routeName, overlayKind, meta, pageProps = {}) {
    if (overlayKind === 'confirm') {
        return confirmTour();
    }

    if (SCREEN_TOURS[routeName] && overlayKind === 'list') {
        return SCREEN_TOURS[routeName]();
    }

    if (meta.isLookup && overlayKind === 'list') {
        return lookupTour({ entity: meta.entity.replace(/s$/, '') || 'item' });
    }

    const { requiredFieldMeta, requiredFieldEntity } = resolveRequiredFieldTourContext(pageProps);
    const tourEntity = requiredFieldEntity ?? resolveRequiredFieldEntityFromRoute(routeName);

    if ((overlayKind === 'create' || overlayKind === 'edit' || overlayKind === 'show') && requiredFieldMeta.length && tourEntity) {
        const dynamicSteps = buildRequiredFieldsTour({
            overlayKind,
            requiredFieldMeta,
            requiredFieldEntity: tourEntity,
            entityLabel: meta.entity,
        });

        if (dynamicSteps.length) {
            return mergeFormExtras(dynamicSteps, FORM_EXTRAS[routeName] ?? []);
        }
    }

    if (overlayKind === 'create' || overlayKind === 'edit') {
        return formModalTour({
            intro: defaultFormIntro(routeName, meta),
            entity: meta.entity,
            extras: FORM_EXTRAS[routeName] ?? [],
        });
    }

    if (overlayKind === 'show') {
        return showModalTour({
            intro: defaultShowIntro(meta),
            entity: meta.entity,
            extras: SHOW_EXTRAS[routeName] ?? [],
        });
    }

    return listTour({
        intro: defaultListIntro(routeName, meta),
        entityPlural: meta.entityPlural,
        extras: LIST_EXTRAS_MERGED[routeName] ?? [],
    });
}

export function resolveTourSteps(pageProps = {}) {
    const { key, route: routeName, overlay } = resolveTourKey();
    const meta = resolveTourMeta(routeName, overlay);
    const steps = buildSteps(routeName, overlay, meta, pageProps);

    return {
        key,
        badge: meta.badge,
        steps,
    };
}

/** Gera entradas esperadas para todas as rotas do routeTabMeta (smoke / documentação). */
export function allRouteTabTourKeys() {
    return Object.keys(routeTabMeta).map((routeName) => `${routeName}::list`);
}
