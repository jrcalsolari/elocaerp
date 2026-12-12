import { conceptStep, marketingFlowStep } from '@/tours/illustratedStep';
import { productMarketingTourStep } from '@/tours/marketingTourStep';
import { isCompactPromoTour } from '@/tours/promoTourCompact';
import { tourTarget } from '@/tours/selectors';

const ROUTE = 'platform.activation.index';

function step(selector, title, description, { side = 'bottom', align = 'start' } = {}) {
    return {
        element: tourTarget(selector),
        popover: { title, description, side, align },
    };
}

/**
 * Passos na tela real: cada um aponta para um elemento pequeno e visível (âncoras grandes, como a coluna
 * inteira, não cabem ao lado de nada e o popover se perde).
 */
function screenSteps() {
    return [
        step(
            '[data-tour="activation-projects-header"]',
            'Comece por um projeto',
            'Cada implantação é um projeto com os próprios XML e decisões. Use o + para criar e clique na lista para alternar entre eles.',
            { side: 'right', align: 'start' },
        ),
        step(
            '[data-tour="activation-journey"]',
            'Seis etapas, sempre à vista',
            'Coleta, Diagnóstico, Propostas, Confirmação, Histórico e Resultado. O selo mostra quantas propostas esperam a sua decisão.',
            { side: 'bottom', align: 'start' },
        ),
        step(
            '[data-tour="activation-upload"]',
            'Envie as notas',
            'Arraste os XML ou um ZIP. A leitura acontece em fila e um arquivo com erro não desfaz o que já foi lido.',
            { side: 'top', align: 'start' },
        ),
        step(
            '[data-tour="activation-ai-assistant"]',
            'Pergunte ao assistente',
            '“O que falta para concluir?” ou “tem conflito de cadastro?”: ele responde sobre o projeto aberto.',
            { side: 'left', align: 'center' },
        ),
        conceptStep(
            'Pronto para começar',
            'Crie um projeto de teste e envie alguns XML para ver as propostas surgirem. Para rever este roteiro, use o botão Tour.',
        ),
    ];
}

export function activationTour() {
    /** Vindo da apresentação principal, capa e "como funciona" já foram vistos: vai direto à tela. */
    if (isCompactPromoTour(ROUTE)) {
        return [
            conceptStep('Agora na tela real', 'Vamos aos pontos que você vai usar: projeto, etapas, envio de notas e assistente.'),
            ...screenSteps(),
        ];
    }

    return [
        productMarketingTourStep(ROUTE),
        marketingFlowStep(ROUTE, {
            title: 'Das notas ao ERP pronto',
            description: 'Você envia o histórico fiscal, a IA propõe e você decide. Nada entra no ERP sozinho.',
        }),
        ...screenSteps(),
    ].filter(Boolean);
}
