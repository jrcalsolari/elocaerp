import { conceptStep, marketingFlowStep } from '@/tours/illustratedStep';
import { productMarketingTourStep } from '@/tours/marketingTourStep';
import { isCompactPromoTour } from '@/tours/promoTourCompact';
import { TOUR, tourTarget } from '@/tours/selectors';

const ROUTE = 'construtor.index';

function step(selector, title, description, options = {}) {
    const { side = 'bottom', align = 'start' } = options;

    return {
        element: tourTarget(selector),
        popover: { title, description, side, align },
    };
}

function screenSteps() {
    return [
        step(
            TOUR.listToolbar,
            'Catálogo de telas',
            'Suas telas em um lugar: rascunho ou publicadas. Busque, exporte e clique na linha para continuar editando.',
        ),
        step(
            TOUR.table,
            'Abrir o studio',
            'Um clique abre chat com a IA + preview ao vivo — sem sair do Gestão Hub.',
        ),
        step(
            '[data-tour="construtor-new-page"]',
            'Comece aqui',
            '“Nova tela”: nome e o que você quer ver. Em seguida o studio ocupa a tela inteira.',
        ),
        step(
            '[data-tour="construtor-suggestions"]',
            'Sem ideia?',
            'Toque numa sugestão pronta — ela já traz o pedido escrito para a IA.',
        ),
        step(
            '[data-tour="tour-more-actions"]',
            'Opcional: conexões',
            'Em “Mais ações” → Conexões, só se precisar de dados de outro sistema. No começo pode ignorar.',
        ),
        {
            popover: {
                title: 'Pronto para testar',
                description: 'Nova tela ou sugestão + um pedido simples. Volte aqui pelo botão Tour quando quiser.',
                side: 'bottom',
                align: 'center',
            },
        },
    ];
}

/**
 * Tour do Construtor — jornada lista → criação → studio → publicação.
 */
export function construtorTour() {
    const compact = isCompactPromoTour(ROUTE);
    const marketing = compact ? null : productMarketingTourStep(ROUTE);

    const intro = compact
        ? [
              conceptStep(
                  'Agora na tela real',
                  'Você já viu o fluxo no resumo — estes pontos mostram onde clicar para criar e publicar sua primeira tela.',
              ),
          ]
        : [
              conceptStep(
                  'O que é, na prática?',
                  'Relatórios e painéis que ainda não existem no menu, com os dados da sua empresa — sem programar.',
              ),
              marketingFlowStep(ROUTE, {
                  title: 'Veja o caminho completo',
                  description: 'Você descreve, a IA monta, você publica e a equipe usa no menu como qualquer função do sistema.',
              }),
          ].filter(Boolean);

    return marketing ? [marketing, ...intro, ...screenSteps()] : [...intro, ...screenSteps()];
}