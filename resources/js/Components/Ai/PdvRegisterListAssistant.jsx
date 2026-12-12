import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie o caixa Balcão 01 na filial principal',
    'Liste os caixas cadastrados',
    'Desative o caixa Caixa 02',
];

export default function PdvRegisterListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.pdv-registers.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.pdv_register_id);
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
            title="Assistente de caixas PDV"
            subtitle="Criar e gerenciar caixas"
            tooltip="Assistente de caixas PDV"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar um caixa (informe filial e conta caixa) ou listar os existentes."
            onUiActions={handleUiActions}
        />
    );
}
