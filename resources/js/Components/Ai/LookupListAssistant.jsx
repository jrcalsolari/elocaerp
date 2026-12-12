import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const LOOKUP_ASSISTANTS = {
    'settings.contact-types.store': {
        route: 'settings.contact-types.index',
        title: 'Assistente de tipos de contato',
        subtitle: 'Criar e gerenciar tipos de contato',
        tooltip: 'Assistente de tipos de contato',
        suggestions: [
            'Crie o tipo Comercial',
            'Liste os tipos de contato',
            'Desative o tipo Financeiro',
        ],
        emptyHint: 'Peça para criar um tipo (ex.: Comercial, Financeiro) ou listar os existentes.',
        openRecordKey: 'contact_type_id',
    },
    'settings.address-types.store': {
        route: 'settings.address-types.index',
        title: 'Assistente de tipos de endereço',
        subtitle: 'Criar e gerenciar tipos de endereço',
        tooltip: 'Assistente de tipos de endereço',
        suggestions: [
            'Crie o tipo Entrega',
            'Liste os tipos de endereço',
            'Marque Cobrança como principal',
        ],
        emptyHint: 'Peça para criar um tipo (ex.: Entrega, Cobrança) ou listar os existentes.',
        openRecordKey: 'address_type_id',
    },
    'settings.partner-origins.store': {
        route: 'settings.partner-origins.index',
        title: 'Assistente de origens',
        subtitle: 'Criar e gerenciar origens de parceiro',
        tooltip: 'Assistente de origens',
        suggestions: [
            'Crie a origem Indicação',
            'Liste as origens cadastradas',
            'Desative a origem Feira/evento',
        ],
        emptyHint: 'Peça para criar uma origem (ex.: Indicação, Site) ou listar as existentes.',
        openRecordKey: 'partner_origin_id',
    },
    'settings.partner-classifications.store': {
        route: 'settings.partner-classifications.index',
        title: 'Assistente de classificações',
        subtitle: 'Criar e gerenciar classificações de parceiro',
        tooltip: 'Assistente de classificações',
        suggestions: [
            'Crie a classificação Premium',
            'Liste as classificações',
            'Renomeie a classificação A',
        ],
        emptyHint: 'Peça para criar uma classificação (ex.: A, Premium) ou listar as existentes.',
        openRecordKey: 'partner_classification_id',
    },
    'settings.sales-channels.store': {
        route: 'settings.sales-channels.index',
        title: 'Assistente de canais',
        subtitle: 'Criar e gerenciar canais de venda',
        tooltip: 'Assistente de canais',
        suggestions: [
            'Crie o canal WhatsApp',
            'Liste os canais de venda',
            'Desative o canal Marketplace',
        ],
        emptyHint: 'Peça para criar um canal (ex.: WhatsApp, Loja) ou listar os existentes.',
        openRecordKey: 'sales_channel_id',
    },
};

export default function LookupListAssistant({
    storeRoute,
    search = '',
    onReloadList,
    onOpenRecord,
    visibleColumnKeys = [],
    columnStorageKey = null,
    tableColumns = [],
}) {
    const config = LOOKUP_ASSISTANTS[storeRoute];

    if (! config) {
        return null;
    }

    const context = {
        route: config.route,
        search,
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    onReloadList?.();
                    break;
                case 'open_record':
                    onOpenRecord?.(action[config.openRecordKey]);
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
            title={config.title}
            subtitle={config.subtitle}
            tooltip={config.tooltip}
            suggestions={config.suggestions}
            emptyHint={config.emptyHint}
            onUiActions={handleUiActions}
        />
    );
}
