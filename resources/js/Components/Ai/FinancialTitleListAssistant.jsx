import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const RECEIVABLE_SUGGESTIONS = [
    'Quanto temos vencido?',
    'Liste os títulos que vencem esta semana',
    'Explique o saldo do título selecionado',
];

const PAYABLE_SUGGESTIONS = [
    'Quanto temos a pagar vencido?',
    'Quais fornecedores concentram as contas?',
    'Confirme o pagamento do título selecionado',
];

export default function FinancialTitleListAssistant({
    direction = 'receivable',
    search = '',
    tql = '',
    summaryCard = '',
    financialTitleId = null,
    onApplyFilter,
    onReloadList,
    onOpenRecord,
}) {
    const route =
        direction === 'payable' ? 'financial.titles.payable' : 'financial.titles.receivable';

    const context = {
        route,
        direction,
        search,
        tql,
        summary_card: summaryCard || undefined,
        financial_title_id: financialTitleId || undefined,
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
                case 'open_record':
                    onOpenRecord?.(action.financial_title_id);
                    break;
                default:
                    break;
            }
        });
    };

    const isPayable = direction === 'payable';

    return (
        <ScreenListAssistant
            context={context}
            title={isPayable ? 'Assistente de contas a pagar' : 'Assistente de contas a receber'}
            subtitle={isPayable ? 'Consultar e registrar pagamentos' : 'Consultar e confirmar recebimentos'}
            tooltip={isPayable ? 'Assistente de contas a pagar' : 'Assistente de contas a receber'}
            suggestions={isPayable ? PAYABLE_SUGGESTIONS : RECEIVABLE_SUGGESTIONS}
            emptyHint="Pergunte sobre vencidos, totais dos cards ou peça para criar ou baixar um título."
            onUiActions={handleUiActions}
            record={financialTitleId ? { entity_type: 'financial_title', id: financialTitleId } : null}
        />
    );
}
