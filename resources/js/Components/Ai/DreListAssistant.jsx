import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Compare o DRE com o mês anterior',
    'Qual a margem líquida deste mês?',
    'Explique a maior linha de despesa',
];

export default function DreListAssistant({
    month = '',
    compare = 'previous_month',
    onApplyDashboardFilters,
}) {
    const context = {
        route: 'financial.reports.dre',
        month: month || undefined,
        compare: compare || undefined,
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
            title="Assistente de DRE"
            subtitle="Demonstrativo e comparações"
            tooltip="Assistente de DRE"
            suggestions={SUGGESTIONS}
            emptyHint="Pergunte sobre receitas, despesas ou peça para comparar períodos."
            onUiActions={handleUiActions}
        />
    );
}
