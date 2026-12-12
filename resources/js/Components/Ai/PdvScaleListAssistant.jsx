import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie a balança Toledo Prix 3',
    'Liste as balanças cadastradas',
    'Adicione um canal COM1 na balança principal',
];

export default function PdvScaleListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.pdv-scales.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.pdv_scale_id);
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
            title="Assistente de balanças PDV"
            subtitle="Criar balanças e canais"
            tooltip="Assistente de balanças PDV"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar uma balança ou gerenciar canais seriais."
            onUiActions={handleUiActions}
        />
    );
}
