import EmptyState from '@/Components/EmptyState';
import SecondaryButton from '@/Components/SecondaryButton';

/**
 * Lista repetível em abas de formulário: estado vazio centralizado e botão de adicionar à direita.
 */
export default function FormCollectionPanel({
    items,
    emptyIcon = 'inbox',
    emptyTitle = 'Nenhum registro',
    emptyMessage,
    addLabel = 'Adicionar',
    onAdd,
    addDisabled = false,
    children,
    title,
    actionLayout = 'footer',
    className = '',
}) {
    const isEmpty = !items || items.length === 0;

    if (isEmpty) {
        return (
            <div className={className}>
                <EmptyState
                    icon={emptyIcon}
                    title={emptyTitle}
                    message={emptyMessage}
                    actionLabel={addLabel}
                    onAction={onAdd}
                    actionVariant="secondary"
                />
            </div>
        );
    }

    const addButton = (
        <SecondaryButton type="button" onClick={onAdd} disabled={addDisabled}>
            {addLabel}
        </SecondaryButton>
    );

    return (
        <div className={`space-y-4 ${className}`}>
            {title && actionLayout === 'header' ? (
                <div className="flex items-center justify-between">
                    <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-100">{title}</h3>
                    {addButton}
                </div>
            ) : title ? (
                <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-100">{title}</h3>
            ) : null}
            {children}
            {actionLayout === 'footer' && (
                <div className="flex justify-end">
                    {addButton}
                </div>
            )}
        </div>
    );
}
