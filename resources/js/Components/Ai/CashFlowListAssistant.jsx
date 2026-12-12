import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Qual o saldo projetado deste mês?',
    'Compare entradas e saídas com o mês anterior',
    'Mostre o fluxo realizado de setembro',
];

export default function CashFlowListAssistant({
    month = '',
    scenario = 'realizado',
    financialAccountId = '',
    branchId = '',
    costCenterId = '',
    onApplyDashboardFilters,
}) {
    const context = {
        route: 'financial.cash-flow.index',
        month: month || undefined,
        scenario: scenario || undefined,
        financial_account_id: financialAccountId || undefined,
        branch_id: branchId || undefined,
        cost_center_id: costCenterId || undefined,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            if (action.type === 'apply_dashboard_filters') {
                onApplyDashboardFilters?.(action.filters ?? {});
            }
        });
    };

    return (
        <ScreenListAssistant
            context={context}
            title="Assistente de fluxo de caixa"
            subtitle="Saldos, projeção e movimentos"
            tooltip="Assistente de fluxo de caixa"
            suggestions={SUGGESTIONS}
            emptyHint="Pergunte sobre saldo, entradas, saídas ou peça para mudar o período."
            onUiActions={handleUiActions}
        />
    );
}
