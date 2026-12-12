import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';
import { router } from '@inertiajs/react';

const SUGGESTIONS = [
    'Cadastre a filial Matriz com CNPJ 27.941.003/0001-86',
    'Quantas filiais ativas existem?',
    'Filtre filiais que são matriz',
];

export default function BranchListAssistant({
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
        route: 'branches.index',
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
                    if (onReloadList) {
                        onReloadList();
                    } else {
                        router.reload({ only: ['branches', 'filters', 'modalProps'] });
                    }
                    break;
                case 'open_record':
                    onOpenRecord?.(action.branch_id);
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
            title="Assistente de filiais"
            subtitle="Cadastrar e consultar filiais"
            tooltip="Assistente de filiais"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar uma filial, consultar o total de cadastros ou filtrar a listagem."
            onUiActions={handleUiActions}
        />
    );
}
