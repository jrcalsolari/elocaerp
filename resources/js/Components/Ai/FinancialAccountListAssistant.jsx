import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre a conta Itaú agência 1234 conta 56789-0',
    'Liste as contas bancárias ativas',
    'Crie um caixa interno chamado Caixa matriz',
];

export default function FinancialAccountListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.financial-accounts.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.financial_account_id);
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
            title="Assistente de contas financeiras"
            subtitle="Criar e gerenciar bancos e caixas"
            tooltip="Assistente de contas financeiras"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar uma conta bancária, caixa ou listar as existentes."
            onUiActions={handleUiActions}
        />
    );
}
