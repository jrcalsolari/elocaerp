import { useLayoutEffect, useRef } from 'react';
import Icon from '@/Components/Icon';
import { formatMoney } from '@/utils/money';
import { isHexColor, resolveStatusTone, statusToneBar } from '@/utils/statusTones';

export default function KanbanColumn({
    column,
    children,
    amountKey = null,
    focused = false,
    dropActive = false,
    onFocus,
    onLoadMore,
    onShowInTable,
    onDragOverColumn,
    onDragLeaveColumn,
    onDropOnColumn,
    loadingMore = false,
}) {
    const tone = resolveStatusTone(column.color);
    const sum = amountKey ? column.sums?.[amountKey] : null;
    const scrollRef = useRef(null);
    const pendingScrollTopRef = useRef(null);
    const remaining = Math.max(0, (column.count ?? 0) - (column.items?.length ?? 0));

    const handleLoadMore = () => {
        if (scrollRef.current) {
            pendingScrollTopRef.current = scrollRef.current.scrollTop;
        }
        onLoadMore?.(column);
    };

    useLayoutEffect(() => {
        if (pendingScrollTopRef.current === null || !scrollRef.current) {
            return;
        }

        scrollRef.current.scrollTop = pendingScrollTopRef.current;
        pendingScrollTopRef.current = null;
    }, [column.items?.length]);

    return (
        <section
            data-kanban-column={column.key}
            onDragOver={(event) => {
                if (!onDragOverColumn) {
                    return;
                }

                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
                onDragOverColumn(column);
            }}
            onDragLeave={() => onDragLeaveColumn?.(column)}
            onDrop={(event) => {
                if (!onDropOnColumn) {
                    return;
                }

                event.preventDefault();
                onDropOnColumn(column);
            }}
            className={`flex min-h-0 w-[19.25rem] shrink-0 snap-start flex-col self-stretch overflow-hidden rounded-2xl bg-gray-200/55 ring-1 ring-gray-300/70 dark:bg-gray-950/50 dark:ring-gray-800 ${
                focused ? 'ring-2 ring-indigo-400' : ''
            } ${dropActive ? 'bg-indigo-100/70 ring-2 ring-indigo-400 dark:bg-indigo-950/40' : ''}`}
        >
            <header className="shrink-0 px-3 pb-2 pt-3">
                <div className="flex items-center gap-2">
                    {column.icon ? (
                        <Icon name={column.icon} className="text-[11px]" style={isHexColor(column.color) ? { color: column.color } : undefined} />
                    ) : (
                        <span
                            className={`h-2 w-2 shrink-0 rounded-full ${isHexColor(column.color) ? '' : statusToneBar[tone]}`}
                            style={isHexColor(column.color) ? { backgroundColor: column.color } : undefined}
                            aria-hidden
                        />
                    )}
                    <button
                        type="button"
                        onClick={() => onFocus?.(column)}
                        className="min-w-0 flex-1 truncate text-left text-[13px] font-semibold text-gray-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-gray-100"
                    >
                        {column.label}
                    </button>
                    <span className="inline-flex min-w-[1.5rem] items-center justify-center rounded-md bg-white px-1.5 py-0.5 text-[11px] font-semibold tabular-nums text-gray-700 shadow-sm ring-1 ring-gray-200/90 dark:bg-gray-900 dark:text-gray-200 dark:ring-gray-700">
                        {column.count}
                    </span>
                    {onShowInTable && column.count > 0 && (
                        <button
                            type="button"
                            onClick={() => onShowInTable(column)}
                            className="inline-flex h-6 w-6 items-center justify-center rounded-md text-gray-400 hover:bg-white hover:text-indigo-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:hover:bg-gray-800 dark:hover:text-indigo-300"
                            title="Ver na tabela"
                            aria-label={`Ver ${column.label} na tabela`}
                        >
                            <Icon name="table" className="text-[11px]" />
                        </button>
                    )}
                </div>
                {sum != null && (
                    <p className="mt-1.5 pl-4 text-sm font-semibold tabular-nums tracking-tight text-gray-900 dark:text-gray-50">
                        {formatMoney(sum)}
                    </p>
                )}
            </header>

            <div
                ref={scrollRef}
                className="kanban-scroll flex min-h-0 flex-1 flex-col gap-2 overflow-x-hidden overflow-y-auto px-2 pb-2"
            >
                {children}
                {column.count === 0 && (
                    <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-gray-300/90 px-3 py-8 text-center dark:border-gray-700">
                        <p className="text-xs text-gray-400 dark:text-gray-500">Nenhum registro nesta etapa</p>
                    </div>
                )}
                {column.has_more && (
                    <button
                        type="button"
                        onClick={handleLoadMore}
                        disabled={loadingMore}
                        className="w-full rounded-lg px-3 py-2 text-xs font-medium text-gray-600 hover:bg-white hover:text-indigo-700 disabled:opacity-60 dark:text-gray-300 dark:hover:bg-gray-900"
                    >
                        {loadingMore ? 'Carregando…' : `Mostrar mais (${remaining})`}
                    </button>
                )}
            </div>
        </section>
    );
}
