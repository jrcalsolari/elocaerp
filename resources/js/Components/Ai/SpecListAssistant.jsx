import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

/**
 * Assistente das telas atendidas pelo copiloto genérico (catálogo de entidades no backend).
 * O agente devolve open_record com a chave "{entityType}_id".
 * `recordId` (registro aberto no modal) e `selectedIds` vão no contexto para as ferramentas inteligentes;
 * `recordType` é o tipo aceito pelo backend (asset, fiscal_document, billing_cycle, field_visit, field_expense...).
 */
export default function SpecListAssistant({
    route,
    entityType,
    title,
    subtitle = null,
    suggestions = [],
    emptyHint = null,
    search = '',
    tql = '',
    onApplyFilter,
    onReloadList,
    onOpenRecord,
    columnStorageKey = null,
    tableColumns = [],
    extraContext = null,
    recordType = null,
    recordId = null,
    selectedIds = null,
}) {
    const context = { ...(extraContext ?? {}), route, search, tql };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'apply_tql':
                    onApplyFilter?.(action.tql);
                    break;
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action[`${entityType}_id`]);
                    break;
                default:
                    break;
            }
        });
    };

    return (
        <ScreenListAssistant
            context={context}
            columnStorageKey={columnStorageKey}
            tableColumns={tableColumns}
            title={title}
            subtitle={subtitle}
            tooltip={title}
            suggestions={suggestions}
            emptyHint={emptyHint}
            onUiActions={handleUiActions}
            record={recordType && recordId ? { entity_type: recordType, id: recordId } : null}
            selectedIds={selectedIds}
        />
    );
}
