import Icon from '@/Components/Icon';
import { ICONS } from '@/config/icons';
import { Link } from '@inertiajs/react';

function ActionButton({ icon, label, onClick, className, href, children }) {
    const baseClass =
        'inline-flex items-center justify-center rounded p-1.5 transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-1';
    const resolvedIcon = icon ?? ICONS.more;
    const content = children ?? <Icon name={resolvedIcon} />;

    if (href) {
        return (
            <Link
                href={href}
                title={label}
                aria-label={label}
                className={`${baseClass} ${className}`}
            >
                {content}
            </Link>
        );
    }

    return (
        <button
            type="button"
            onClick={onClick}
            title={label}
            aria-label={label}
            className={`${baseClass} ${className}`}
        >
            {content}
        </button>
    );
}

export default function TableRowActions({
    onEdit,
    onDelete,
    onCancel,
    editLabel = 'Editar',
    deleteLabel = 'Excluir',
    cancelLabel = 'Cancelar',
    extraActions = [],
}) {
    return (
        <div className="flex items-center gap-1">
            {extraActions.map((action) => (
                <ActionButton
                    key={action.key ?? action.label}
                    icon={action.icon}
                    label={action.label}
                    onClick={action.onClick}
                    href={action.href}
                    className={action.className ?? 'text-gray-600 hover:text-indigo-600 dark:text-gray-400 dark:hover:text-indigo-400'}
                >
                    {action.children}
                </ActionButton>
            ))}
            {onEdit && (
                <ActionButton
                    icon={ICONS.edit}
                    label={editLabel}
                    onClick={onEdit}
                    className="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300"
                />
            )}
            {onCancel && (
                <ActionButton
                    icon={ICONS.cancel}
                    label={cancelLabel}
                    onClick={onCancel}
                    className="text-amber-600 hover:text-amber-800 dark:text-amber-400 dark:hover:text-amber-300"
                />
            )}
            {onDelete && (
                <ActionButton
                    icon={ICONS.delete}
                    label={deleteLabel}
                    onClick={onDelete}
                    className="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
                />
            )}
        </div>
    );
}
