import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie a conta 3.1 Receita de locação (receita)',
    'Liste as contas de receita',
    'Inative a conta 4.1 Despesas administrativas',
];

export default function ChartOfAccountListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.chart-of-accounts.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.chart_of_account_id);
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
            title="Assistente de plano de contas"
            subtitle="Criar e gerenciar contas contábeis"
            tooltip="Assistente de plano de contas"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar uma conta (ex.: 3.1 Receita de locação) ou listar as existentes."
            onUiActions={handleUiActions}
        />
    );
}
