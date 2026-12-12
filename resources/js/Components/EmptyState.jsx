import { Link } from '@inertiajs/react';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { ICONS } from '@/config/icons';

export default function EmptyState({
    icon = 'inbox',
    title = 'Nenhum registro encontrado',
    message,
    actionLabel,
    actionHref,
    onAction,
    actionVariant = 'primary',
    children,
}) {
    const ActionButton = actionVariant === 'secondary' ? SecondaryButton : PrimaryButton;

    return (
        <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-indigo-200 bg-gradient-to-b from-indigo-50/70 to-white px-6 py-12 text-center dark:border-indigo-900 dark:from-indigo-950/30 dark:to-gray-900">
            <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-indigo-100 text-indigo-600 shadow-sm dark:bg-indigo-950 dark:text-indigo-300">
                <i className={`fa-solid fa-${icon} text-xl`} />
            </div>
            <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{title}</h3>
            {message && (
                <p className="mt-1 max-w-sm text-sm text-gray-500 dark:text-gray-400">{message}</p>
            )}
            {(actionLabel && (actionHref || onAction)) && (
                <div className="mt-4">
                    {actionHref ? (
                        <Link href={actionHref}>
                            <ActionButton type="button" icon={ICONS.create}>{actionLabel}</ActionButton>
                        </Link>
                    ) : (
                        <ActionButton type="button" icon={ICONS.create} onClick={onAction}>
                            {actionLabel}
                        </ActionButton>
                    )}
                </div>
            )}
            {children}
        </div>
    );
}
