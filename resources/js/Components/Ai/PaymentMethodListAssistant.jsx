import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Cadastre PIX à vista, disponível no PDV',
    'Liste as formas de pagamento ativas',
    'Crie boleto bancário com 3 parcelas',
];

export default function PaymentMethodListAssistant({
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'settings.payment-methods.index',
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.payment_method_id);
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
            title="Assistente de formas de pagamento"
            subtitle="Criar e gerenciar formas de pagamento"
            tooltip="Assistente de formas de pagamento"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para cadastrar PIX, boleto, cartão ou listar as formas existentes."
            onUiActions={handleUiActions}
        />
    );
}
