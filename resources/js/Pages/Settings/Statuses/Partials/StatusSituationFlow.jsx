import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import TransitionRules from '@/Pages/Settings/Statuses/Partials/TransitionRules';
import { useWorkflowDraft } from '@/Pages/Settings/Statuses/Partials/useWorkflowDraft';
import { useState } from 'react';

function TargetRow({ situation, situationId, draft, workflow }) {
    const [rulesOpen, setRulesOpen] = useState(false);
    const reason = draft.unsupportedReason(situationId, situation.id);
    const edge = draft.edge(situationId, situation.id);
    const index = Object.values(draft.edges).findIndex((item) => item.from_id === situationId && item.to_id === situation.id);

    return (
        <li className={`rounded-xl border p-3 ${edge ? 'border-indigo-200 bg-white dark:border-indigo-900 dark:bg-gray-900' : 'border-gray-200 bg-gray-50/60 dark:border-gray-800 dark:bg-gray-900/40'}`}>
            <label className={`flex items-center gap-3 ${reason ? 'cursor-not-allowed' : 'cursor-pointer'}`} title={reason ?? undefined}>
                <input
                    type="checkbox"
                    className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40"
                    checked={Boolean(edge)}
                    disabled={Boolean(reason) || !workflow.editable}
                    onChange={(event) => draft.toggle(situationId, situation.id, event.target.checked)}
                />
                <StatusBadge label={situation.label} color={situation.color} icon={situation.icon} />
                {reason && <span className="text-xs text-gray-400">{reason}</span>}
                {edge && workflow.editable && (
                    <button
                        type="button"
                        onClick={(event) => {
                            event.preventDefault();
                            setRulesOpen((open) => !open);
                        }}
                        className="ml-auto inline-flex items-center gap-1 text-xs text-gray-500 hover:text-indigo-600"
                    >
                        <Icon name="sliders" /> Regras
                    </button>
                )}
            </label>
            {edge && rulesOpen && (
                <TransitionRules
                    edge={edge}
                    onChange={(patch) => draft.update(situationId, situation.id, patch)}
                    fieldOptions={workflow.field_options}
                    permissionOptions={workflow.permission_options}
                    error={index >= 0 ? draft.errors[`transitions.${index}.condition_tql`] : null}
                />
            )}
        </li>
    );
}

/** Aba Fluxo: para quais situações o registro pode ir a partir desta. */
export default function StatusSituationFlow({ workflow, situationId, onSaved }) {
    const draft = useWorkflowDraft(workflow);
    const others = (workflow?.situations ?? []).filter((situation) => situation.id !== situationId && situation.is_active);
    const firstError = Object.entries(draft.errors).find(([key]) => !key.endsWith('condition_tql'))?.[1];

    if (!workflow) {
        return null;
    }

    return (
        <div className="space-y-4">
            <p className="text-sm text-gray-600 dark:text-gray-300">
                Marque para quais situações um registro pode passar a partir desta. As que o sistema não permite ficam desabilitadas, com o motivo ao lado.
            </p>
            {!workflow.editable && (
                <p className="flex items-center gap-2 rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                    <Icon name="robot" /> Neste módulo o caminho é definido pelo sistema.
                </p>
            )}
            <ul className="grid gap-2 xl:grid-cols-2">
                {others.map((situation) => (
                    <TargetRow key={situation.id} situation={situation} situationId={situationId} draft={draft} workflow={workflow} />
                ))}
            </ul>
            {firstError && <p className="text-sm text-red-600">{firstError}</p>}
            {workflow.editable && (
                <div className="flex items-center justify-end gap-2">
                    {draft.dirty && <span className="text-xs text-amber-600">Alterações ainda não salvas.</span>}
                    <button type="button" disabled={!draft.dirty || draft.processing} onClick={draft.reset} className="rounded-lg px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 disabled:opacity-40 dark:text-gray-300 dark:hover:bg-gray-800">
                        Descartar
                    </button>
                    <button type="button" disabled={!draft.dirty || draft.processing} onClick={() => draft.save(onSaved)} className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-40">
                        <Icon name="floppy-disk" className="mr-1.5" /> Salvar caminhos
                    </button>
                </div>
            )}
        </div>
    );
}
