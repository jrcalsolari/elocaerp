import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Quanto foi baixado este mês?',
    'Liste as últimas baixas de recebimento',
    'Estorne a baixa selecionada',
];

export default function SettlementListAssistant({
    search = '',
    tql = '',
    summaryCard = '',
    financialSettlementId = null,
    onApplyFilter,
    onReloadList,
}) {
    const context = {
        route: 'financial.settlements.index',
        search,
        tql,
        summary_card: summaryCard || undefined,
        financial_settlement_id: financialSettlementId || undefined,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'apply_tql':
                    onApplyFilter?.(action.tql);
                    break;
                case 'reload_list':
                    onReloadList?.();
                    break;
                default:
                    break;
            }
        });
    };

    return (
        <ScreenListAssistant
            context={context}
            title="Assistente de baixas"
            subtitle="Consultar e estornar baixas"
            tooltip="Assistente de baixas"
            suggestions={SUGGESTIONS}
            emptyHint="Pergunte sobre totais, baixas recentes ou registre uma nova baixa."
            onUiActions={handleUiActions}
        />
    );
}
