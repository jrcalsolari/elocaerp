/** Atalhos do terminal PDV — teclas de função F2–F9 (F1 reservado pelo navegador). */
export const PDV_SHORTCUT_EVENT = 'pdv-terminal-shortcut';

export const PDV_TERMINAL_SHORTCUTS = [
    { keys: 'F7', label: 'Ver atalhos', action: 'shortcuts' },
    { keys: 'F2', label: 'Nova busca', action: 'search' },
    { keys: 'F3', label: 'Quantidade', action: 'quantity' },
    { keys: 'F4', label: 'Adicionar produto', action: 'add' },
    { keys: 'F6', label: 'Finalizar venda', action: 'finalize' },
    { keys: 'F8', label: 'Operações de caixa', action: 'cash-ops' },
    { keys: 'F9', label: 'Indicar cliente', action: 'partner' },
];

const FUNCTION_KEY_ACTIONS = {
    F2: 'search',
    F3: 'quantity',
    F4: 'add',
    F6: 'finalize',
    F7: 'shortcuts',
    F8: 'cash-ops',
    F9: 'partner',
};

/**
 * @returns {'shortcuts'|'search'|'quantity'|'add'|'finalize'|'cash-ops'|'partner'|null}
 */
export function resolvePdvTerminalShortcut(event) {
    const { altKey, ctrlKey, metaKey, shiftKey, code, key } = event;

    if (altKey || ctrlKey || metaKey || shiftKey) {
        return null;
    }

    return FUNCTION_KEY_ACTIONS[code] ?? FUNCTION_KEY_ACTIONS[key] ?? null;
}

export function dispatchPdvTerminalShortcut(action) {
    if (!action) {
        return;
    }

    window.dispatchEvent(new CustomEvent(PDV_SHORTCUT_EVENT, { detail: { action } }));
}

export function executePdvTerminalShortcut(action, handlers) {
    if (!action || !handlers) {
        return;
    }

    switch (action) {
        case 'shortcuts':
            handlers.onShowShortcuts?.();
            break;
        case 'search':
            handlers.resetEntry?.();
            break;
        case 'quantity':
            handlers.qtyRef?.current?.focus();
            handlers.qtyRef?.current?.select?.();
            break;
        case 'add':
            handlers.addCurrentLine?.();
            break;
        case 'finalize':
            if ((handlers.cartLength ?? 0) > 0) {
                handlers.setPayOpen?.(true);
            }
            break;
        case 'cash-ops':
            handlers.onOpenCashOps?.();
            break;
        case 'partner':
            handlers.setShowPartnerField?.(true);
            break;
        default:
            break;
    }
}
