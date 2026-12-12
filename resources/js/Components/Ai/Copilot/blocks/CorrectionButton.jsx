import Icon from '@/Components/Icon';
import { useCopilotActions } from './CopilotActionsContext';

/**
 * Pede ao Auditar que prepare a correção de uma verificação. Só propõe: a gravação passa pelo cartão de aprovação.
 * O servidor só envia "correction" quando o usuário tem permissão para a correção.
 */
export default function CorrectionButton({ correction }) {
    const actions = useCopilotActions();

    if (! correction?.check_key || ! actions?.canRun('audit')) {
        return null;
    }

    return (
        <button
            type="button"
            disabled={actions.busy}
            onClick={() => actions.run('audit', { check_key: correction.check_key })}
            title="O copiloto prepara a ação; nada é gravado sem a sua confirmação."
            className="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-indigo-700 shadow-sm transition hover:border-indigo-400 hover:bg-indigo-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-indigo-800 dark:bg-gray-900 dark:text-indigo-200 dark:hover:bg-indigo-950/50"
        >
            <Icon name="wand-magic-sparkles" className="text-[10px]" />
            {correction.label}
        </button>
    );
}
