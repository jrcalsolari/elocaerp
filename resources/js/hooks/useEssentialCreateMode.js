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
