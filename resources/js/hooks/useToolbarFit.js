import { useLayoutEffect } from 'react';

/**
 * Etapas da barra das listagens, da mais completa para a mais compacta. A primeira que cabe sem estourar vence:
 * - row: filtros e ações na mesma linha, com rótulos;
 * - row-icons: mesma linha, botões secundários só com ícone;
 * - stack: busca numa linha e ações na seguinte, com rótulos;
 * - stack-icons: em duas linhas, secundários só com ícone;
 * - stack-compact: em duas linhas, todos só com ícone, inclusive o principal (pulada quando há mais de um
 *   botão principal: dois "+" iguais não dizem nada);
 * - wrap: último recurso, secundários só com ícone, principais com rótulo e as ações quebram em mais linhas.
 */
export const TOOLBAR_FIT_LEVELS = ['row', 'row-icons', 'stack', 'stack-icons', 'stack-compact', 'wrap'];

const ICON_LEVELS = new Set(['row-icons', 'stack-icons', 'stack-compact', 'wrap']);

const COLLAPSIBLE_SELECTOR = ':is(button, a):has(> i, > svg, > span > i)';

const PRIMARY_SELECTOR = ':is(button, a).bg-indigo-600';

const POPOVER_SELECTOR = ".absolute, .fixed, [role='menu'], [role='dialog']";

function overflows(element) {
    return element ? element.scrollWidth > element.clientWidth + 1 : false;
}

/** Botão que vira só ícone ganha dica com o próprio rótulo (mantém o nome acessível pelo texto). */
function ensureTooltips(actions) {
    actions.querySelectorAll(COLLAPSIBLE_SELECTOR).forEach((element) => {
        if (element.getAttribute('title') || element.closest(POPOVER_SELECTOR)) {
            return;
        }

        const label = element.textContent?.replace(/\s+/g, ' ').trim();

        if (label) {
            element.setAttribute('title', label);
        }
    });
}

/**
 * Ajusta a barra (busca + filtros + ações) à largura disponível, sem esconder ações nem quebrar botões
 * em várias linhas: mede o próprio cabeçalho e escolhe a primeira etapa de TOOLBAR_FIT_LEVELS que cabe.
 */
export default function useToolbarFit(rootRef, actionsRef) {
    useLayoutEffect(() => {
        const root = rootRef.current;

        if (!root || typeof ResizeObserver === 'undefined') {
            return undefined;
        }

        let frame = null;
        let lastWidth = null;

        const fit = () => {
            frame = null;
            const actions = actionsRef.current;
            lastWidth = root.clientWidth;

            const primaryCount = actions
                ? [...actions.querySelectorAll(PRIMARY_SELECTOR)].filter((element) => !element.closest(POPOVER_SELECTOR)).length
                : 0;

            for (const level of TOOLBAR_FIT_LEVELS) {
                if (level === 'stack-compact' && primaryCount > 1) {
                    continue;
                }

                root.dataset.fit = level;

                const stacked = level.startsWith('stack') || level === 'wrap';
                const doesNotFit = stacked ? overflows(actions) : overflows(root);

                if (!doesNotFit || level === 'wrap') {
                    break;
                }
            }

            if (actions && ICON_LEVELS.has(root.dataset.fit)) {
                ensureTooltips(actions);
            }
        };

        const schedule = () => {
            if (frame === null) {
                frame = window.requestAnimationFrame(fit);
            }
        };

        fit();

        const resizeObserver = new ResizeObserver(() => {
            if (root.clientWidth !== lastWidth) {
                schedule();
            }
        });
        resizeObserver.observe(root);

        /** Ações que aparecem depois (ex.: barra de seleção em massa) mudam a largura necessária. */
        const mutationObserver = new MutationObserver(schedule);
        mutationObserver.observe(root, { childList: true, subtree: true, characterData: true });

        return () => {
            resizeObserver.disconnect();
            mutationObserver.disconnect();

            if (frame !== null) {
                window.cancelAnimationFrame(frame);
            }
        };
    }, [rootRef, actionsRef]);
}
