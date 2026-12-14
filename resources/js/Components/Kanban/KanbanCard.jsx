import KanbanCardActions from '@/Components/Kanban/KanbanCardActions';
import { partitionKanbanActions } from '@/Components/Kanban/kanbanActions';
import { isHexColor, resolveStatusTone, statusToneBorder } from '@/utils/statusTones';
import { Link } from '@inertiajs/react';
import { useRef } from 'react';

export default function KanbanCard({
    row,
    tone = 'gray',
    selected = false,
    focused = false,
    flashed = false,
    dragging = false,
    draggable = false,
    href = null,
    onClick,
    onDragStart,
    onDragEnd,
    actions = [],
    children,
}) {
    const resolvedTone = resolveStatusTone(tone);
    const { inline, menu } = partitionKanbanActions(actions);
    const blockDragRef = useRef(false);
    const bodyClassName = 'block w-full px-3 pb-2.5 pt-2.5 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500';
    const handleBodyClick = () => onClick?.(row);
    const handleBodyKeyDown = (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            handleBodyClick();
        }
    };

    const body = href ? (
        <Link href={href} className={bodyClassName}>
            {children}
        </Link>
    ) : draggable ? (
        <div
            role="button"
            tabIndex={0}
            onClick={handleBodyClick}
            onKeyDown={handleBodyKeyDown}
            className={bodyClassName}
        >
            {children}
        </div>
    ) : (
        <button type="button" onClick={handleBodyClick} className={bodyClassName}>
            {children}
        </button>
    );

    return (
        <article
            data-kanban-card
            data-kanban-id={row?.id}
            draggable={draggable}
            onPointerDown={(event) => {
                const node = event.target instanceof Element ? event.target : event.target?.parentElement;
                blockDragRef.current = Boolean(node?.closest?.('[data-kanban-actions]'));
            }}
            onDragStart={(event) => {
                if (!draggable || blockDragRef.current) {
                    event.preventDefault();
                    return;
                }

                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(row?.id ?? ''));
                onDragStart?.(event, row);
            }}
            onDragEnd={(event) => {
                if (!draggable) {
                    return;
                }

                onDragEnd?.(event, row);
            }}
            style={isHexColor(tone) ? { borderLeftColor: tone } : undefined}
            className={`shrink-0 overflow-hidden rounded-xl border border-gray-200/90 bg-white text-left shadow-[0_1px_2px_rgba(15,23,42,0.05)] transition-shadow duration-150 hover:border-gray-300 hover:shadow-[0_10px_24px_-16px_rgba(15,23,42,0.45)] dark:border-gray-700/80 dark:bg-gray-900 dark:hover:border-gray-600 ${isHexColor(tone) ? '' : statusToneBorder[resolvedTone]} border-l-[3px] ${
                focused || flashed ? 'ring-2 ring-indigo-400 ring-offset-1 dark:ring-offset-gray-950' : ''
            } ${flashed ? 'bg-indigo-50/80 dark:bg-indigo-950/40' : ''} ${selected ? 'outline outline-2 outline-indigo-500' : ''} ${
                draggable ? 'cursor-grab active:cursor-grabbing' : ''
            } ${dragging ? 'opacity-40' : ''}`}
        >
            {body}
            <KanbanCardActions inline={inline} menu={menu} />
        </article>
    );
}
