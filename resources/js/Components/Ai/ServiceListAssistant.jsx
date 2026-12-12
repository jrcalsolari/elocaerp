import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre o serviço Manutenção SKU MAN-001 a R$ 150, unidade HR',
    'Quantos serviços ativos existem?',
    'Filtre serviços com preço acima de 100',
];

export default function ServiceListAssistant({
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
        route: 'services.index',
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
                    onOpenRecord?.(action.service_id ?? action.product_id);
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
            title="Assistente de serviços"
            subtitle="Cadastrar e consultar serviços"
            tooltip="Assistente de serviços"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar um serviço, consultar o catálogo ou filtrar a listagem."
            onUiActions={handleUiActions}
        />
    );
}
