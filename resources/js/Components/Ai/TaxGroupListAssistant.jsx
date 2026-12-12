import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie tributação Lucro Real com ICMS CST 00 18%',
    'Liste as tributações ativas',
    'Defina Simples Nacional como padrão',
];

export default function TaxGroupListAssistant({
    search = '',
    tql = '',
    onApplyFilter,
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'fiscal.tax-groups.index',
        search,
        tql,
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
                    onOpenRecord?.(action.tax_group_id);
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
            title="Assistente de tributações"
            subtitle="Cadastrar e gerenciar grupos tributários"
            tooltip="Assistente de tributações"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar uma tributação, consultar regras ICMS ou filtrar a listagem."
            onUiActions={handleUiActions}
        />
    );
}
