import { resolveFormTone } from '@/config/formVisual';

export default function FormRepeatableCard({
    title,
    icon = null,
    badge = null,
    onRemove,
    removeLabel = 'Remover',
    tone = 'slate',
    children,
    className = '',
}) {
    const visual = resolveFormTone(tone);

    return (
        <div
            className={`overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900 ${className}`.trim()}
        >
            <div className={`flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-2.5 ${visual.header} dark:border-gray-800`}>
                <div className="flex min-w-0 items-center gap-2.5">
                    {icon && (
                        <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${visual.icon}`}>
                            <i className={`fa-solid fa-${icon} text-sm`} aria-hidden />
                        </span>
                    )}
                    <h3 className="truncate text-sm font-semibold text-gray-800 dark:text-gray-100">{title}</h3>
                    {badge}
                </div>
                {onRemove && (
                    <button
                        type="button"
                        onClick={onRemove}
                        className="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40"
                    >
                        <i className="fa-solid fa-trash-can" aria-hidden />
                        {removeLabel}
                    </button>
                )}
            </div>
            <div className="p-4">{children}</div>
        </div>
    );
}
