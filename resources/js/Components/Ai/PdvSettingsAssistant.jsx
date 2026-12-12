import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';
import { router } from '@inertiajs/react';

const SUGGESTIONS = [
    'Defina o cliente padrão AO CONSUMIDOR',
    'Configure plano de contas de vendas PDV',
    'Ative exigência de vendedor no balcão',
];

export default function PdvSettingsAssistant() {
    const context = {
        route: 'settings.pdv-settings.index',
    };

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_page':
                    router.reload({ preserveScroll: true });
                    break;
                default:
                    break;
            }
        });
    };

    return (
        <ScreenListAssistant
            context={context}
            title="Assistente PDV"
            subtitle="Configurações do balcão"
            tooltip="Assistente de configurações PDV"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para alterar planos de contas, cliente padrão, canal de venda ou regras do balcão."
            onUiActions={handleUiActions}
        />
    );
}
