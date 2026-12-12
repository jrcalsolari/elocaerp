import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';
import { router } from '@inertiajs/react';

const SUGGESTIONS = [
    'Liste campos configuráveis deste módulo',
    'Torne o campo e-mail obrigatório',
    'Remova obrigatoriedade do campo celular',
];

export default function FormRequiredFieldAssistant({
    entityType,
    scope,
}) {
    const context = {
        route: 'settings.form-required-fields.index',
        entity_type: entityType,
        scope,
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
            title="Assistente de obrigatoriedade"
            subtitle="Campos exigidos no cadastro"
            tooltip="Assistente de campos obrigatórios"
            suggestions={SUGGESTIONS}
            emptyHint="Peça para listar campos configuráveis ou marcar/desmarcar um campo como obrigatório."
            onUiActions={handleUiActions}
        />
    );
}
