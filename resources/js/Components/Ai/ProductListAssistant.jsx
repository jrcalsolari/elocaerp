import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre uma furadeira SKU FUR-001 a R$ 350, unidade UN, para venda e locação',
    'Quantos produtos ativos existem?',
    'Filtre produtos com locação habilitada',
];

export default function ProductListAssistant({
    search = '',
    tql = '',
    onApplyFilter,
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
    recordId = null,
}) {
    const context = {
        route: 'products.index',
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
                    onOpenRecord?.(action.product_id);
                    break;
                default:
                    break;
            }
        });
    };

    return (
        <ScreenListAssistant
            record={recordId ? { entity_type: 'product', id: recordId } : null}
            context={context}
            visibleColumnKeys={visibleColumnKeys}
            columnStorageKey={columnStorageKey}
            tableColumns={tableColumns}
            title="Assistente de produtos"
            subtitle="Cadastrar e consultar produtos"
            tooltip="Assistente de produtos"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar um produto, consultar o estoque de cadastros ou filtrar a listagem."
            onUiActions={handleUiActions}
        />
    );
}
