import Icon from '@/Components/Icon';
import TableRowActionsMenu from '@/Components/TableRowActionsMenu';
import { kanbanActionTone } from '@/Components/Kanban/kanbanActions';
import { Link } from '@inertiajs/react';

const toneClass = {
    default: 'text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-indigo-300',
    edit: 'text-indigo-600 hover:bg-indigo-50 hover:text-indigo-800 dark:text-indigo-300 dark:hover:bg-gray-800 dark:hover:text-indigo-200',
    warning: 'text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-gray-800',
    danger: 'text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-gray-800',
};

function ActionControl({ action, labeled = false }) {
    const className = `inline-flex h-7 items-center justify-center gap-1 rounded-md transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 ${
        labeled ? 'max-w-[9.5rem] px-1.5' : 'w-7'
    } ${toneClass[kanbanActionTone(action)]}`;
    const content = action.children ?? <Icon name={action.icon ?? 'ellipsis'} className="text-[13px]" />;

    const label = labeled ? (
        <span className="truncate text-[11px] font-medium">{action.label}</span>
    ) : null;

    if (action.href) {
        return (
            <Link href={action.href} title={action.label} aria-label={action.label} className={className}>
                {content}
                {label}
            </Link>
        );
    }

    return (
        <button type="button" title={action.label} aria-label={action.label} onClick={action.onClick} className={className}>
            {content}
            {label}
        </button>
    );
}

export default function KanbanCardActions({ inline = [], menu = [] }) {
    if (inline.length === 0 && menu.length === 0) {
        return null;
    }

    const labeled = inline.length > 0 && inline.length <= 2;

    return (
        <div
            data-kanban-actions
            className="flex items-center gap-0.5 border-t border-gray-100 bg-white px-1.5 py-1 dark:border-gray-800 dark:bg-gray-900"
            onClick={(event) => event.stopPropagation()}
            onKeyDown={(event) => event.stopPropagation()}
        >
            {inline.map((action) => (
                <ActionControl key={action.key ?? action.label} action={action} labeled={labeled} />
            ))}
            {menu.length > 0 && (
                <div className="ml-auto">
                    <TableRowActionsMenu
                        items={menu}
                        triggerClassName="h-7 w-7 p-0 text-gray-500 hover:bg-indigo-50 hover:text-indigo-700 dark:hover:bg-gray-800"
                    />
                </div>
            )}
        </div>
    );
}
