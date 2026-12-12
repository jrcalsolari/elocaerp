import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie modelo Contrato de locação padrão',
    'Liste modelos de contrato ativos',
    'Renomeie o modelo Contrato locação',
];

export default function ContractTemplateListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'fiscal.contract-templates.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.contract_template_id);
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
            title="Assistente de modelos de contrato"
            subtitle="Cadastrar modelos para locação"
            tooltip="Assistente de modelos de contrato"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar um modelo, listar os existentes ou alterar o conteúdo."
            onUiActions={handleUiActions}
        />
    );
}
