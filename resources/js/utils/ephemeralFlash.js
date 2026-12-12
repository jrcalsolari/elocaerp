/**
 * O cache da aba é a página viva (router-alive), não o envelope da visita.
 * Toast, impressão e modal de redirect existem só na resposta que os trouxe.
 * Restaurar a aba não pode reaplicar esse flash.
 *
 * @see https://bhuh12.github.io/vue-router-tab/api/router-alive.html
 */

const EPHEMERAL_FLASH_KEYS = [
    'success',
    'error',
    'status',
    'relation_saved',
    'workspace_modal',
    'fiscal_event_print',
    'sale_bill_result',
];

/**
 * @param {Record<string, unknown>|null|undefined} pageProps
 */
export function stripEphemeralPageProps(pageProps) {
    if (!pageProps || typeof pageProps !== 'object') {
        return pageProps;
    }

    const flash = pageProps.flash;

    if (!flash || typeof flash !== 'object') {
        return pageProps;
    }

    let changed = false;
    const nextFlash = { ...flash };

    for (const key of EPHEMERAL_FLASH_KEYS) {
        if (nextFlash[key] != null && nextFlash[key] !== '') {
            nextFlash[key] = null;
            changed = true;
        }
    }

    if (!changed) {
        return pageProps;
    }

    return {
        ...pageProps,
        flash: nextFlash,
    };
}

/**
 * Partial reload preserva props de fora do `only`.
 * Flash ausente nessa lista é resto da visita anterior, não um aviso novo.
 *
 * @param {{ only?: string[], except?: string[] }|null|undefined} visit
 */
export function visitDeliversFlash(visit) {
    const except = visit?.except;

    if (Array.isArray(except) && except.includes('flash')) {
        return false;
    }

    const only = visit?.only;

    if (Array.isArray(only) && only.length > 0) {
        return only.includes('flash');
    }

    return true;
}
