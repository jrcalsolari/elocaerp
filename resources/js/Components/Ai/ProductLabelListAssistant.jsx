import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie uma etiqueta térmica 50×30 com nome, SKU e código de barras',
    'Modelo Pimaco 6180 com nome e preço',
    'Liste os modelos que já existem',
];

export default function ProductLabelListAssistant({
    search = '',
    tql = '',
    onReloadList,
    onOpenStudio,
    onCloseStudio,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.product-labels.index',
        search,
        tql,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_studio':
                    if (action.label_id) {
                        onOpenStudio?.(action.label_id, action);
                    }
                    break;
                case 'close_studio':
                    onCloseStudio?.(action.label_id);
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
            title="Assistente de etiquetas"
            subtitle="Criar e ajustar modelos"
            tooltip="Assistente de etiquetas"
            suggestions={SUGGESTIONS}
            emptyHint="Peça um modelo novo com medidas e colunas, ou peça para ajustar um existente. O assistente cria e abre o designer sozinho."
            onUiActions={handleUiActions}
        />
    );
}
