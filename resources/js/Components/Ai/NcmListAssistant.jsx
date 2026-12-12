import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre o NCM 33051000',
    'Liste os NCMs sincronizados',
    'Sincronize o catálogo NCM com a BrasilAPI',
];

export default function NcmListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'fiscal.ncms.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.ncm_id);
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
            title="Assistente de NCM"
            subtitle="Cadastrar e consultar códigos NCM"
            tooltip="Assistente de NCM"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar um NCM, buscar por código ou sincronizar com a BrasilAPI."
            onUiActions={handleUiActions}
        />
    );
}
