/**
 * Modo create essencial (§17): no 1º paint só o mínimo da tarefa; edit mantém form completo.
 */
export function useEssentialCreateMode(recordId) {
    return !recordId;
}

/** Oculta campo quando há só uma opção e estamos no create essencial. */
export function hideWhenSingleOption(options, essentialCreate) {
    return essentialCreate && Array.isArray(options) && options.length <= 1;
}

/** Contexto (filial/depósito) com 0 ou 1 opção não precisa aparecer em create nem edit. */
export function hasChoice(options) {
    return Array.isArray(options) && options.length > 1;
}

const CONTEXT_STORAGE_PREFIX = 'form-context:';

function contextStorageKey(scope) {
    const host = typeof window !== 'undefined' ? window.location.host : 'default';

    return `${CONTEXT_STORAGE_PREFIX}${host}:${scope}`;
}

/**
 * Último contexto (filial, depósito…) usado pelo usuário neste tenant/escopo.
 * Escopo: agrupa telas que compartilham o mesmo contexto (ex.: 'commercial', 'operation').
 * @param {string} scope
 * @returns {Record<string, string|number>}
 */
export function readRememberedContext(scope) {
    if (typeof window === 'undefined') {
        return {};
    }

    try {
        const raw = window.localStorage.getItem(contextStorageKey(scope));

        return raw ? JSON.parse(raw) ?? {} : {};
    } catch {
        return {};
    }
}

/**
 * Grava (merge) o contexto escolhido para virar default no próximo create.
 * @param {string} scope
 * @param {Record<string, string|number|null>} values
 */
export function rememberContext(scope, values) {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        const next = { ...readRememberedContext(scope), ...values };
        window.localStorage.setItem(contextStorageKey(scope), JSON.stringify(next));
    } catch {
        // localStorage indisponível: segue com o default do tenant.
    }
}

/**
 * Default de contexto para o create: último usado (se ainda existir nas opções) → principal → primeira.
 * @param {Array<Record<string, any>>} options
 * @param {string|number|null|undefined} rememberedId
 * @param {(option: Record<string, any>) => boolean} [isMain]
 * @returns {string|number|null}
 */
export function resolveContextDefault(options, rememberedId, isMain = (option) => Boolean(option?.is_main)) {
    if (!Array.isArray(options) || options.length === 0) {
        return null;
    }

    if (rememberedId !== undefined && rememberedId !== null && rememberedId !== '') {
        const remembered = options.find((option) => String(option.id) === String(rememberedId));

        if (remembered) {
            return remembered.id;
        }
    }

    return (options.find(isMain) ?? options[0]).id;
}
