import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie campo texto "observacao" para parceiros clientes',
    'Liste campos extras de produtos',
    'Desative o campo "referencia_interna"',
];

export default function CustomFieldListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.custom-fields.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.custom_field_id);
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
            title="Assistente de campos extras"
            subtitle="Criar e gerenciar campos"
            tooltip="Assistente de campos extras"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar um campo extra (módulo, chave, tipo) ou listar os existentes."
            onUiActions={handleUiActions}
        />
    );
}
