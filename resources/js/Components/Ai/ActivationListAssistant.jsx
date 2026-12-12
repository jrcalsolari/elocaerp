import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';
import { router } from '@inertiajs/react';

const SUGGESTIONS = [
    'Qual o status do projeto e o que falta para concluir?',
    'Quantas propostas comerciais pendentes há?',
    'Existem arquivos com erro ou conflitos de cadastro?',
];

export default function ActivationListAssistant({ selectedProjectId = null }) {
    const context = () => ({
        route: 'platform.activation.index',
        activation_project_id: selectedProjectId ?? undefined,
    });

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'reload_list':
                    router.reload({
                        only: [
                            'selectedProject',
                            'files',
                            'proposals',
                            'readiness',
                            'insights',
                            'advisor',
                            'projects',
                        ],
                    });
                    break;
                default:
                    break;
            }
        });
    };

    return (
        <ScreenListAssistant
            context={context}
            title="Assistente do Implanter Agent"
            subtitle="Diagnóstico e próximos passos (somente leitura)"
            tooltip="Assistente do Implanter Agent"
            suggestions={SUGGESTIONS}
            emptyHint="Pergunte sobre pendências, conflitos, prontidão ou o checklist do projeto selecionado."
            onUiActions={handleUiActions}
            dataTour="activation-ai-assistant"
        />
    );
}