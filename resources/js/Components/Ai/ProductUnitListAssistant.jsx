import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie a unidade CX — Caixa',
    'Liste as unidades cadastradas',
    'Renomeie a unidade UN para Unidade',
];

export default function ProductUnitListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.product-units.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.product_unit_id);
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
            title="Assistente de unidades"
            subtitle="Criar e gerenciar unidades"
            tooltip="Assistente de unidades"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar uma unidade (ex.: UN, CX, KG) ou listar as existentes."
            onUiActions={handleUiActions}
        />
    );
}
