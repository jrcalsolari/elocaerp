import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre atividade 14.01 Manutenção e reparo com ISS 5%',
    'Liste as atividades cadastradas',
    'Filtre atividades ativas',
];

export default function ServiceActivityListAssistant({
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
        route: 'fiscal.service-activities.index',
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
                    onOpenRecord?.(action.service_activity_id);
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
            title="Assistente de atividades"
            subtitle="Cadastrar atividades fiscais LC 116"
            tooltip="Assistente de atividades de serviço"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar uma atividade fiscal, consultar LC 116 ou filtrar a listagem."
            onUiActions={handleUiActions}
        />
    );
}
