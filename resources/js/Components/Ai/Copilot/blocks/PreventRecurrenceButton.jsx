import Icon from '@/Components/Icon';
import { useCopilotActions } from './CopilotActionsContext';

/**
 * "Nunca mais deixe isso acontecer": pede ao copiloto uma proposta de agente na Central para o achado.
 * Só aparece com permissão na Central (o servidor marca a ferramenta como disponível) e nada é criado sem confirmação.
 */
export default function PreventRecurrenceButton({ title, probeRef = null, detail = null }) {
    const actions = useCopilotActions();

    if (! title || ! actions?.canRun('prevent_recurrence')) {
        return null;
    }

    return (
        <button
            type="button"
            disabled={actions.busy}
            onClick={() => actions.run('prevent_recurrence', {
                title: String(title).slice(0, 200),
                ...(probeRef ? { probe_ref: String(probeRef).slice(0, 80) } : {}),
                ...(detail ? { detail: String(detail).slice(0, 500) } : {}),
            })}
            title="Propõe um agente na Central que vigia ou corrige este problema. Nada é criado sem a sua confirmação."
            className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700 shadow-sm transition hover:border-emerald-400 hover:bg-emerald-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-emerald-800 dark:bg-gray-900 dark:text-emerald-200 dark:hover:bg-emerald-950/50"
        >
            <Icon name="shield-heart" className="text-[10px]" />
            Nunca mais deixe isso acontecer
        </button>
    );
}
