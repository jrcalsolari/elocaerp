import DefaultKanbanCardBody from '@/Components/Kanban/DefaultKanbanCardBody';
import { KanbanEntityProvider } from '@/Components/Kanban/KanbanEntityContext';
import KanbanCard from '@/Components/Kanban/KanbanCard';
import KanbanColumn from '@/Components/Kanban/KanbanColumn';
import { useKanbanShortcuts } from '@/hooks/useKanbanShortcuts';
import { useEffect, useState } from 'react';

export default function KanbanBoard({
    columns = [],
    loading = false,
    amountKey = null,
    entity = null,
    renderCard,
    cardActions,
    cardHref = null,
    onCardClick,
    onCardMove,
    onLoadMore,
    onShowInTable,
    onToggleView,
    flashId = null,
}) {
    const [focusedKey, setFocusedKey] = useState(null);
    const [localFlashId, setLocalFlashId] = useState(null);
    const [dragState, setDragState] = useState(null);
    const [dropColumnKey, setDropColumnKey] = useState(null);
    const dragEnabled = typeof onCardMove === 'function';

    const { cursor, keyboardActive } = useKanbanShortcuts({
        enabled: true,
        columns,
        onToggleView,
        onOpenCard: onCardClick,
        onFocusColumn: (column) => {
            setFocusedKey(column.key);
            document.querySelector(`[data-kanban-column="${column.key}"]`)?.scrollIntoView({
                behavior: 'smooth',
                inline: 'center',
                block: 'nearest',
            });
        },
    });

    useEffect(() => {
        const col = columns[cursor.column];
        const row = col?.items?.[cursor.card];
        if (!row) {
            return;
        }
        document.querySelector(`[data-kanban-id="${row.id}"]`)?.scrollIntoView({
            block: 'nearest',
            behavior: 'smooth',
        });
        // Só com atalhos de teclado — não quando a coluna ganha itens (carregar mais).
    }, [cursor.column, cursor.card]);

    useEffect(() => {
        if (!flashId) {
            return undefined;
        }

        setLocalFlashId(String(flashId));
        const timer = window.setTimeout(() => setLocalFlashId(null), 1800);

        return () => window.clearTimeout(timer);
    }, [flashId]);

    const clearDragState = () => {
        setDragState(null);
        setDropColumnKey(null);
    };

    const handleDropOnColumn = (column) => {
        if (!dragState || !dragEnabled) {
            clearDragState();
            return;
        }

        if (dragState.fromColumnKey !== column.key) {
            onCardMove(dragState.row, dragState.fromColumnKey, column.key);
        }

        clearDragState();
    };

    return (
        <KanbanEntityProvider entity={entity}>
            <div
                className="flex h-full min-h-0 flex-1 flex-col overflow-hidden"
                data-tour="tour-kanban"
                data-kanban-board
            >
                <div className="kanban-scroll flex h-full min-h-0 flex-1 items-stretch gap-3 overflow-x-auto overflow-y-hidden scroll-smooth snap-x px-3 py-3">
                {columns.map((column, columnIndex) => (
                    <KanbanColumn
                        key={column.key}
                        column={column}
                        amountKey={amountKey}
                        focused={focusedKey === column.key}
                        dropActive={dropColumnKey === column.key}
                        onFocus={(next) => setFocusedKey((current) => (current === next.key ? null : next.key))}
                        onLoadMore={onLoadMore}
                        onShowInTable={onShowInTable}
                        onDragOverColumn={dragEnabled ? (next) => setDropColumnKey(next.key) : undefined}
                        onDragLeaveColumn={dragEnabled ? () => setDropColumnKey(null) : undefined}
                        onDropOnColumn={dragEnabled ? handleDropOnColumn : undefined}
                        loadingMore={loading}
                    >
                        {(column.items ?? []).map((row, cardIndex) => (
                            <KanbanCard
                                key={row.id}
                                row={row}
                                tone={column.color}
                                focused={keyboardActive && columnIndex === cursor.column && cardIndex === cursor.card}
                                flashed={localFlashId === String(row.id)}
                                dragging={dragState?.row?.id === row.id}
                                draggable={dragEnabled}
                                href={typeof cardHref === 'function' ? cardHref(row) : cardHref}
                                onClick={onCardClick}
                                onDragStart={dragEnabled ? () => setDragState({ row, fromColumnKey: column.key }) : undefined}
                                onDragEnd={dragEnabled ? clearDragState : undefined}
                                actions={
                                    typeof cardActions === 'function'
                                        ? (cardActions(row) ?? [])
                                        : (cardActions ?? [])
                                }
                            >
                                {renderCard ? (
                                    renderCard(row, column)
                                ) : (
                                    <DefaultKanbanCardBody row={row} amountKey={amountKey} />
                                )}
                            </KanbanCard>
                        ))}
                    </KanbanColumn>
                ))}

                {columns.length === 0 && (
                    <div className="flex min-h-0 flex-1 items-center justify-center rounded-2xl border border-dashed border-gray-300 px-6 text-center text-sm text-gray-500 dark:border-gray-700">
                        Nenhum registro no filtro atual. Ajuste a busca ou o filtrar avançado.
                    </div>
                )}
                </div>
            </div>
        </KanbanEntityProvider>
    );
}
