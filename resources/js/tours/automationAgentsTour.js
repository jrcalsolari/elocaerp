import { requestAutomationWorkspaceTab } from '@/tours/automationWorkspaceTab';
import { conceptStep, marketingFlowStep } from '@/tours/illustratedStep';
import { productMarketingTourStep } from '@/tours/marketingTourStep';
import { isCompactPromoTour } from '@/tours/promoTourCompact';
import { TOUR, tourTarget } from '@/tours/selectors';

const ROUTE = 'automation.agents.index';

function clickAutomationTab(tabId) {
    return () => requestAutomationWorkspaceTab(tabId);
}

function step(selector, title, description, { side = 'bottom', align = 'start', onBeforeHighlight = null } = {}) {
    return {
        element: tourTarget(selector),
        popover: { title, description, side, align },
        ...(onBeforeHighlight ? { onBeforeHighlight } : {}),
    };
}

function tabSteps() {
    return [
        step(
            TOUR.screen,
            'Tour pelas abas',
            'Próximo troca de aba automaticamente — é assim que você navega no dia a dia.',
            { side: 'bottom', align: 'start' },
        ),
        step(
            '[data-tour="tour-tabs"]',
            'Abas',
            'Agentes, Fluxos, Atalhos, Conexões, Auditoria.',
            { side: 'bottom', align: 'start', onBeforeHighlight: clickAutomationTab('agents') },
        ),
        step(
            '[data-tour="tour-create"]',
            'Cargo personalizado',
            'Quando o catálogo não cobre sua regra. O fluxo é quem executa.',
            { side: 'left', align: 'end', onBeforeHighlight: clickAutomationTab('agents') },
        ),
        step(
            '[data-tour="automation-agents-modules"]',
            'Por módulo',
            'Comercial, Operação, Financeiro… exemplos prontos para adaptar.',
            { side: 'right', align: 'start', onBeforeHighlight: clickAutomationTab('agents') },
        ),
        step(
            '[data-tour="automation-agents-cards"]',
            'Cartões',
            'Missão em uma frase e fluxos vinculados.',
            { side: 'top', align: 'start', onBeforeHighlight: clickAutomationTab('agents') },
        ),
        step(
            '[data-tour="automation-agent-card-sample"]',
            'Detalhe do cartão',
            'Fluxos, execuções recentes e ajuste de autonomia.',
            { side: 'top', align: 'start', onBeforeHighlight: clickAutomationTab('agents') },
        ),
        step(
            '[data-tour-automation-flows-picker]',
            'Fluxos',
            'Verde = ligado. Escolha um para ver gatilho e desenho.',
            { side: 'right', align: 'start', onBeforeHighlight: clickAutomationTab('flows') },
        ),
        step(
            '[data-tour="automation-flow-status"]',
            'Gatilho',
            'Quando dispara e interruptor ligado/desligado.',
            { side: 'bottom', align: 'start', onBeforeHighlight: clickAutomationTab('flows') },
        ),
        step(
            '[data-tour-automation-flow-canvas]',
            'Desenho',
            'Setas mostram a ordem: condição → agente → aviso/API.',
            { side: 'top', align: 'start', onBeforeHighlight: clickAutomationTab('flows') },
        ),
        step(
            '[data-tour="automation-shortcuts"]',
            'Atalhos',
            'Filtros salvos para reusar nos fluxos.',
            { side: 'top', align: 'start', onBeforeHighlight: clickAutomationTab('shortcuts') },
        ),
        step(
            '[data-tour="automation-connections"]',
            'Conexões',
            'APIs externas — opcional no início.',
            { side: 'top', align: 'start', onBeforeHighlight: clickAutomationTab('connections') },
        ),
        step(
            '[data-tour="automation-audit"]',
            'Auditoria',
            'O que já rodou — confira antes de deixar fluxo crítico ligado.',
            { side: 'top', align: 'start', onBeforeHighlight: clickAutomationTab('audit') },
        ),
        {
            popover: {
                title: 'Boa prática',
                description: 'Fluxo modelo desligado → ler desenho → ligar e olhar auditoria. Tour disponível no botão à direita.',
                side: 'bottom',
                align: 'center',
            },
        },
    ];
}

export function automationAgentsTour() {
    const compact = isCompactPromoTour(ROUTE);
    const marketing = compact ? null : productMarketingTourStep(ROUTE);

    const intro = compact
        ? [
              conceptStep(
                  'Mãos na central',
                  'O fluxo você já viu na apresentação — agora passamos por cada aba na ordem.',
              ),
          ]
        : [
              conceptStep(
                  'Agentes em uma frase',
                  'Tarefas repetitivas quando um evento acontece no ERP — com histórico do que rodou.',
              ),
              marketingFlowStep(ROUTE, {
                  title: 'Como funciona',
                  description: 'Algo acontece no ERP, o fluxo ligado dispara, o agente executa e tudo fica na auditoria.',
              }),
          ].filter(Boolean);

    return marketing ? [marketing, ...intro, ...tabSteps()] : [...intro, ...tabSteps()];
}