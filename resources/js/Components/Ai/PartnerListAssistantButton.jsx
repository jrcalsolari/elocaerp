import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

export default function PartnerListAssistantButton({
    partnerRole = null,
    search = '',
    tql = '',
    visibleColumnKeys = [],
    onApplyFilter,
    onReloadList,
    onOpenRecord,
    recordId = null,
}) {
    const context = {
        route: partnerRole?.indexRoute ?? route().current(),
        partner_role: partnerRole?.kind ?? null,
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
                    onOpenRecord?.(action.partner_id);
                    break;
                default:
                    break;
            }
        });
    };

    return (
        <ScreenListAssistant
            record={recordId ? { entity_type: 'partner', id: recordId } : null}
            context={context}
            visibleColumnKeys={visibleColumnKeys}
            title="Assistente IA"
            tooltip="Assistente IA"
            dataTour="tour-ai-assistant"
            onUiActions={handleUiActions}
        />
    );
}
