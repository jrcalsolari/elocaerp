import { cockpitVoiceShortcutLabel } from '@/config/cockpitVoice';
import { conceptStep } from '@/tours/illustratedStep';
import { tourTarget } from '@/tours/selectors';

export const GIA_SHORTCUT_TOUR_TARGET = '[data-tour="gia-shortcut"]';

/**
 * Apresentação da Gia exibida uma vez, ao concluir o onboarding, antes da primeira saudação por voz.
 *
 * @param {string} agentName
 * @returns {Array<Record<string, unknown>>}
 */
export function giaIntroTourSteps(agentName = 'Gia') {
    const shortcut = cockpitVoiceShortcutLabel();

    return [
        conceptStep(
            `Conheça a ${agentName}`,
            `A ${agentName} é a assistente de IA do Gestão Hub. Ela conhece os dados da sua empresa: responde perguntas, abre telas e prepara cadastros e lançamentos, sempre pedindo a sua confirmação antes de gravar.`,
        ),
        {
            element: tourTarget(GIA_SHORTCUT_TOUR_TARGET),
            popover: {
                title: `Como chamar a ${agentName}`,
                description: `Clique aqui no menu lateral ou use o atalho ${shortcut} em qualquer tela. Ela abre no Cockpit, pronta para ouvir.`,
                side: 'right',
                align: 'end',
            },
        },
        conceptStep(
            `Como falar com a ${agentName}`,
            `Fale naturalmente, como falaria com uma pessoa: “quanto vence esta semana?”, “cadastre um cliente”. Libere o microfone quando o navegador pedir; a conversa também aparece escrita na tela. Ao concluir, a ${agentName} vai te cumprimentar.`,
        ),
    ];
}
