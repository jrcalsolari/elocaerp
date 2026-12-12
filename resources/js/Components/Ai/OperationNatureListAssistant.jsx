import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie natureza Venda interna CFOP 5102',
    'Liste naturezas de locação',
    'Vincule natureza à tributação Simples Nacional',
];

export default function OperationNatureListAssistant({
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
        route: 'fiscal.operation-natures.index',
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
                    onOpenRecord?.(action.operation_nature_id);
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
            title="Assistente de naturezas"
            subtitle="Cadastrar naturezas de operação"
            tooltip="Assistente de naturezas"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar uma natureza, consultar CFOPs ou filtrar a listagem."
            onUiActions={handleUiActions}
        />
    );
}
