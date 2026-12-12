import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';
import { router } from '@inertiajs/react';

const SUGGESTIONS = [
    'Resuma o último relatório fiscal e os maiores riscos.',
    'Quais propostas tributárias estão pendentes?',
    'Explique uma divergência de ICMS entre XML e motor.',
];

export default function ActivationFiscalListAssistant({ selectedProjectId = null }) {
    const context = () => ({
        route: 'platform.activation.index',
        delegated_agent: 'activation.fiscal',
        activation_project_id: selectedProjectId ?? undefined,
    });

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            if (action.type === 'reload_list') {
                router.reload({
                    only: [
                        'fiscalAnalysisReport',
                        'fiscalPendingByKind',
                        'proposals',
                        'selectedProject',
                    ],
                });
            }
        });
    };

    return (
        <ScreenListAssistant
            context={context}
            title="Assistente fiscal do Implanter Agent"
            subtitle="Relatório determinístico e propostas tributárias"
            tooltip="Assistente fiscal"
            suggestions={SUGGESTIONS}
            emptyHint="Pergunte sobre o último relatório, achados ou propostas na aba Tributação."
            onUiActions={handleUiActions}
            dataTour="activation-fiscal-ai-assistant"
        />
    );
}