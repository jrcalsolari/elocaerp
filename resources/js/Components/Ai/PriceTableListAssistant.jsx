import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const SUGGESTIONS = [
    'Crie tabela de venda 2026 e coloque FUR-001 a R$ 350',
    'Liste as tabelas de preço existentes',
    'Crie tabela de locação com faixas 1, 7 e 30 dias',
];

export default function PriceTableListAssistant({
    search = '',
    tql = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const context = {
        route: 'commercial.price-tables.index',
        search,
        tql,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action.price_table_id);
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
            title="Assistente de tabelas de preço"
            subtitle="Criar tabelas e definir preços"
            tooltip="Assistente de tabelas de preço"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para criar uma tabela de venda ou locação e incluir preços por SKU."
            onUiActions={handleUiActions}
        />
    );
}
