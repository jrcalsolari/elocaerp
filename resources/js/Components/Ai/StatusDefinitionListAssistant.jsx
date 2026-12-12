import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie situação "aprovado" verde para orçamentos',
    'Liste situações do módulo locação',
    'Marque "pendente" como padrão em vendas',
];

export default function StatusDefinitionListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.statuses.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.status_definition_id);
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
            title="Assistente de situações"
            subtitle="Criar e gerenciar status"
            tooltip="Assistente de situações"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar uma situação (informe módulo, chave e rótulo) ou listar as existentes."
            onUiActions={handleUiActions}
        />
    );
}
