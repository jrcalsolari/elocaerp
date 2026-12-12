import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie o centro ADM — Administrativo',
    'Liste os centros de custo cadastrados',
    'Inative o centro VENDAS',
];

export default function CostCenterListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.cost-centers.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.cost_center_id);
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
            title="Assistente de centros de custo"
            subtitle="Criar e gerenciar centros de custo"
            tooltip="Assistente de centros de custo"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar um centro (ex.: ADM, VENDAS) ou listar os existentes."
            onUiActions={handleUiActions}
        />
    );
}
