const MAX_INLINE_ACTIONS = 5;

/**
 * Separa as ações do card no mesmo critério da linha da tabela:
 * ícones visíveis e o restante no menu. `placement: 'menu'` força o menu.
 */
export function partitionKanbanActions(actions = []) {
    const inline = [];
    const menu = [];

    for (const action of actions) {
        if (!action) {
            continue;
        }

        if (action.placement === 'menu') {
            menu.push(action);
            continue;
        }

        inline.push(action);
    }

    if (inline.length > MAX_INLINE_ACTIONS) {
        menu.unshift(...inline.splice(MAX_INLINE_ACTIONS));
    }

    return { inline, menu };
}

export function kanbanActionTone(action) {
    if (action?.tone === 'danger' || action?.key === 'delete' || action?.key === 'cancel') {
        return 'danger';
    }

    if (action?.tone === 'warning') {
        return 'warning';
    }

    if (action?.key === 'edit') {
        return 'edit';
    }

    return 'default';
}
