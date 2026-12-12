import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre alíquota SP para RJ 12%',
    'Liste alíquotas de MG',
    'Sincronize alíquotas interestaduais',
];

export default function InterstateRateListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'fiscal.interstate-rates.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.interstate_rate_id);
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
            title="Assistente ICMS interestadual"
            subtitle="Alíquotas entre UFs (catálogo central)"
            tooltip="Assistente ICMS interestadual"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar um par de UFs, consultar alíquotas ou sincronizar o catálogo."
            onUiActions={handleUiActions}
        />
    );
}
