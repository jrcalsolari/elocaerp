import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre o depósito PRD com nome Principal',
    'Quantos depósitos ativos existem?',
    'Filtre depósitos da filial Matriz',
];

export default function WarehouseListAssistant({
    search = '',
    tql = '',
    onApplyFilter,
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.warehouses.index',
        search,
        tql,
    };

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
                    onOpenRecord?.(action.warehouse_id);
                    break;
                default:
                    break;
            }
        });
    };

    return (
        <ScreenListAssistant
            context={context}
            visibleColumnKeys={visibleColumnKeys}
            columnStorageKey={columnStorageKey}
            tableColumns={tableColumns}
            title="Assistente de depósitos"
            subtitle="Cadastrar e consultar depósitos"
            tooltip="Assistente de depósitos"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar um depósito, consultar o total de cadastros ou filtrar a listagem."
            onUiActions={handleUiActions}
        />
    );
}
