import { useKanbanEntity } from '@/Components/Kanban/KanbanEntityContext';
import { defaultCardMeta } from '@/Components/Kanban/kanbanCardMeta';
import { useStatusCatalog } from '@/Components/StatusBadge';

export function KanbanMetaChip({ children }) {
    return (
        <span className="inline-flex max-w-full truncate rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
            {children}
        </span>
    );
}

export default function DefaultKanbanCardBody({ row, amountKey, title, subtitle, badge, children, when, entityType = null }) {
    const contextEntity = useKanbanEntity();
    const catalog = useStatusCatalog(entityType ?? contextEntity);
    const meta = defaultCardMeta(row, amountKey, catalog.labels);
    const displayWhen = when ?? meta.when;

    return (
        <div>
            <div className="flex items-start gap-2">
                <p className="min-w-0 flex-1 truncate text-[13px] font-semibold tracking-tight text-gray-900 dark:text-gray-50">
                    {title ?? meta.title}
                </p>
                {badge}
            </div>
            {(subtitle ?? meta.subtitle) && (
                <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                    {subtitle ?? meta.subtitle}
                </p>
            )}
            {children}
            {(meta.amount || displayWhen) && (
                <div className="mt-2.5 flex items-end justify-between gap-3">
                    <span className={`min-w-0 truncate text-[11px] ${meta.overdue ? 'font-medium text-red-600 dark:text-red-400' : 'text-gray-400 dark:text-gray-500'}`}>
                        {displayWhen}
                    </span>
                    {meta.amount && (
                        <span className="shrink-0 text-[13px] font-semibold tabular-nums tracking-tight text-gray-900 dark:text-gray-50">
                            {meta.amount}
                        </span>
                    )}
                </div>
            )}
        </div>
    );
}
