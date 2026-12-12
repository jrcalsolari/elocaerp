import SearchableScrollPanel from '@/Components/SearchableScrollPanel';
import { useMemo, useState } from 'react';

function reorderKeys(order, draggedKey, targetKey) {
    if (! draggedKey || ! targetKey || draggedKey === targetKey) {
        return order;
    }

    const without = order.filter((key) => key !== draggedKey);
    const targetIndex = without.indexOf(targetKey);

    if (targetIndex === -1) {
        return order;
    }

    const next = [...without];
    next.splice(targetIndex, 0, draggedKey);

    return next;
}

function ColumnPickerRow({
    column,
    checked,
    draggable,
    isDragOver,
    onToggle,
    onDragStart,
    onDragEnter,
    onDragEnd,
    onDrop,
}) {
    return (
        <div
            draggable={draggable}
            onDragStart={(event) => {
                if (! draggable) {
                    event.preventDefault();

                    return;
                }

                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', column.key);
                onDragStart?.(column.key);
            }}
            onDragOver={(event) => {
                if (! draggable) {
                    return;
                }

                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            }}
            onDragEnter={(event) => {
                if (! draggable) {
                    return;
                }

                event.preventDefault();
                onDragEnter?.(column.key);
            }}
            onDragEnd={() => onDragEnd?.()}
            onDrop={(event) => {
                if (! draggable) {
                    return;
                }

                event.preventDefault();
                onDrop?.(column.key);
            }}
            className={`flex items-center gap-2 px-3 py-2 text-sm transition ${
                isDragOver ? 'bg-indigo-50 dark:bg-indigo-950/40' : 'hover:bg-gray-50 dark:hover:bg-gray-800'
            } ${draggable ? 'cursor-grab active:cursor-grabbing' : ''}`}
        >
            <span
                aria-hidden
                className={`flex w-4 shrink-0 justify-center text-gray-400 ${draggable ? '' : 'opacity-30'}`}
                title={draggable ? 'Arraste para reordenar' : 'Limpe a pesquisa para reordenar'}
            >
                <i className="fa-solid fa-grip-vertical text-xs" />
            </span>
            <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-2">
                <input
                    type="checkbox"
                    checked={checked}
                    onChange={() => onToggle(column.key)}
                />
                <span className="truncate">{column.label}</span>
            </label>
        </div>
    );
}

export default function ColumnPickerPanel({
    columns,
    columnOrder,
    visibleKeys,
    open,
    onOrderChange,
    onToggleColumn,
}) {
    const [draggedKey, setDraggedKey] = useState(null);
    const [dragOverKey, setDragOverKey] = useState(null);
    const [searchActive, setSearchActive] = useState(false);

    const orderedColumns = useMemo(() => {
        const byKey = Object.fromEntries(columns.map((column) => [column.key, column]));
        const ordered = columnOrder
            .map((key) => byKey[key])
            .filter(Boolean);

        columns.forEach((column) => {
            if (! ordered.some((item) => item.key === column.key)) {
                ordered.push(column);
            }
        });

        return ordered;
    }, [columnOrder, columns]);

    const handleDrop = (targetKey) => {
        if (! draggedKey) {
            return;
        }

        onOrderChange(reorderKeys(columnOrder, draggedKey, targetKey));
        setDraggedKey(null);
        setDragOverKey(null);
    };

    const draggable = ! searchActive;

    return (
        <SearchableScrollPanel
            items={orderedColumns}
            getLabel={(column) => column.label}
            getKey={(column) => column.key}
            searchPlaceholder="Pesquisar coluna..."
            open={open}
            maxHeightClass="max-h-72"
            onQueryChange={setSearchActive}
        >
            {(filteredColumns) => (
                <>
                    <div className="border-b border-gray-100 px-3 py-1.5 text-[11px] text-gray-500 dark:border-gray-700 dark:text-gray-400">
                        {draggable
                            ? 'Arraste para definir a ordem na tabela e na exportação.'
                            : 'Limpe a pesquisa para reordenar as colunas.'}
                    </div>
                    {filteredColumns.map((column) => (
                        <ColumnPickerRow
                            key={column.key}
                            column={column}
                            checked={visibleKeys.includes(column.key)}
                            draggable={draggable}
                            isDragOver={dragOverKey === column.key && draggedKey !== column.key}
                            onToggle={onToggleColumn}
                            onDragStart={setDraggedKey}
                            onDragEnter={setDragOverKey}
                            onDragEnd={() => {
                                setDraggedKey(null);
                                setDragOverKey(null);
                            }}
                            onDrop={handleDrop}
                        />
                    ))}
                </>
            )}
        </SearchableScrollPanel>
    );
}
