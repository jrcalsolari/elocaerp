import { useEffect, useState } from 'react';

function isTypingTarget(target) {
    if (!target || !(target instanceof HTMLElement)) {
        return false;
    }

    const tag = target.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
        return true;
    }

    return target.isContentEditable || Boolean(target.closest('[role="dialog"], [data-tour-surface="overlay"]'));
}

export function useKanbanShortcuts({
    enabled,
    columns = [],
    onToggleView,
    onOpenCard,
    onFocusColumn,
}) {
    const [cursor, setCursor] = useState({ column: 0, card: 0 });
    const [keyboardActive, setKeyboardActive] = useState(false);

    useEffect(() => {
        if (!enabled) {
            return undefined;
        }

        const handler = (event) => {
            if (isTypingTarget(event.target)) {
                return;
            }

            if (event.shiftKey && (event.key === 'V' || event.key === 'v') && !event.ctrlKey && !event.metaKey && !event.altKey) {
                event.preventDefault();
                onToggleView?.();
                return;
            }

            if (event.key >= '1' && event.key <= '9') {
                const index = Number(event.key) - 1;
                if (columns[index]) {
                    event.preventDefault();
                    setKeyboardActive(true);
                    setCursor({ column: index, card: 0 });
                    onFocusColumn?.(columns[index], index);
                }
                return;
            }

            if (event.key === 'j' || event.key === 'k') {
                event.preventDefault();
                setKeyboardActive(true);
                setCursor((current) => {
                    const col = columns[current.column] ?? columns[0];
                    const count = col?.items?.length ?? 0;
                    if (count === 0) {
                        return current;
                    }
                    const nextCard = event.key === 'j'
                        ? Math.min(count - 1, current.card + 1)
                        : Math.max(0, current.card - 1);
                    return { column: current.column, card: nextCard };
                });
                return;
            }

            if (event.key === 'h' || event.key === 'l') {
                event.preventDefault();
                setKeyboardActive(true);
                setCursor((current) => {
                    const nextCol = event.key === 'l'
                        ? Math.min(columns.length - 1, current.column + 1)
                        : Math.max(0, current.column - 1);
                    return { column: nextCol, card: 0 };
                });
                return;
            }

            if (event.key === 'Enter') {
                const col = columns[cursor.column];
                const row = col?.items?.[cursor.card];
                if (row) {
                    event.preventDefault();
                    onOpenCard?.(row);
                }
            }
        };

        window.addEventListener('keydown', handler);

        return () => window.removeEventListener('keydown', handler);
    }, [columns, cursor.card, cursor.column, enabled, onFocusColumn, onOpenCard, onToggleView]);

    return { cursor, setCursor, keyboardActive };
}
