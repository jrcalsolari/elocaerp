import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import TransitionRules from '@/Pages/Settings/Statuses/Partials/TransitionRules';
import { useWorkflowDraft } from '@/Pages/Settings/Statuses/Partials/useWorkflowDraft';
import { useState } from 'react';

/** Matriz de transições do módulo (linhas = de, colunas = para). */
export default function StatusWorkflowMatrix({ workflow, onSaved }) {
    const draft = useWorkflowDraft(workflow);
    const [selected, setSelected] = useState(null);
    const situations = workflow?.situations ?? [];
    const selectedEdge = selected ? draft.edge(selected.from, selected.to) : null;
    const nameOf = (id) => situations.find((situation) => situation.id === id)?.label ?? '';
    const errorList = Object.values(draft.errors);

    if (!workflow) {
        return <p className="p-6 text-sm text-gray-500">Carregando fluxo…</p>;
    }

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3 text-xs text-gray-500">
                <span><Icon name="square-check" className="text-indigo-600" /> transição permitida</span>
                <span><Icon name="ban" /> o sistema não permite (passe o mouse para ver o motivo)</span>
                <span><Icon name="gear" /> clique no nome da célula ativa para configurar regras</span>
                {!workflow.editable && <span className="font-semibold text-gray-700 dark:text-gray-200"><Icon name="robot" /> Fluxo conduzido pelo sistema (somente leitura).</span>}
            </div>
            <div className="overflow-auto rounded-xl border border-gray-200 dark:border-gray-700">
                <table className="min-w-full text-sm">
                    <thead className="bg-gray-50 dark:bg-gray-900">
                        <tr>
                            <th className="sticky left-0 z-10 bg-gray-50 px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:bg-gray-900">De ↓ / Para →</th>
                            {situations.map((situation) => (
                                <th key={situation.id} className="px-2 py-2 text-center align-bottom">
                                    <StatusBadge label={situation.label} color={situation.color} icon={situation.icon} />
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {situations.map((from) => (
                            <tr key={from.id}>
                                <th className="sticky left-0 z-10 bg-white px-3 py-2 text-left dark:bg-gray-950">
                                    <StatusBadge label={from.label} color={from.color} icon={from.icon} />
                                </th>
                                {situations.map((to) => {
                                    if (from.id === to.id) {
                                        return <td key={to.id} className="bg-gray-50 dark:bg-gray-900" />;
                                    }

                                    const reason = draft.unsupportedReason(from.id, to.id);
                                    const edge = draft.edge(from.id, to.id);
                                    const isSelected = selected?.from === from.id && selected?.to === to.id;

                                    return (
                                        <td key={to.id} className={`px-2 py-1.5 text-center ${isSelected ? 'bg-indigo-50 dark:bg-indigo-950/40' : ''}`} title={reason ?? undefined}>
                                            {reason ? (
                                                <Icon name="ban" className="text-gray-300 dark:text-gray-700" />
                                            ) : (
                                                <span className="inline-flex items-center gap-1">
                                                    <input
                                                        type="checkbox"
                                                        className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                                        checked={Boolean(edge)}
                                                        disabled={!workflow.editable}
                                                        aria-label={`${from.label} para ${to.label}`}
                                                        onChange={(event) => {
                                                            draft.toggle(from.id, to.id, event.target.checked);
                                                            setSelected(event.target.checked ? { from: from.id, to: to.id } : null);
                                                        }}
                                                    />
                                                    {edge && workflow.editable && (
                                                        <button type="button" onClick={() => setSelected({ from: from.id, to: to.id })} className="text-[0.7rem] text-gray-400 hover:text-indigo-600" aria-label="Configurar regras">
                                                            <Icon name={edge.requires_comment || edge.required_permission || edge.condition_tql || edge.required_fields?.length ? 'sliders' : 'gear'} />
                                                        </button>
                                                    )}
                                                </span>
                                            )}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {selectedEdge && (
                <div className="rounded-xl border border-indigo-200 p-4 dark:border-indigo-900">
                    <p className="text-sm font-semibold text-gray-800 dark:text-gray-100">
                        {nameOf(selected.from)} <Icon name="arrow-right" className="mx-1 text-gray-400" /> {nameOf(selected.to)}
                    </p>
                    <TransitionRules
                        edge={selectedEdge}
                        onChange={(patch) => draft.update(selected.from, selected.to, patch)}
                        fieldOptions={workflow.field_options}
                        permissionOptions={workflow.permission_options}
                    />
                </div>
            )}

            {errorList.length > 0 && (
                <ul className="space-y-1 text-sm text-red-600">
                    {errorList.map((message) => <li key={message}>{message}</li>)}
                </ul>
            )}

            {workflow.editable && (
                <div className="flex items-center justify-end gap-2">
                    {draft.dirty && <span className="text-xs text-amber-600">Alterações ainda não salvas.</span>}
                    <button type="button" disabled={!draft.dirty || draft.processing} onClick={draft.reset} className="rounded-lg px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 disabled:opacity-40 dark:text-gray-300 dark:hover:bg-gray-800">
                        Descartar
                    </button>
                    <button type="button" disabled={!draft.dirty || draft.processing} onClick={() => draft.save(onSaved)} className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-40">
                        <Icon name="floppy-disk" className="mr-1.5" /> Salvar fluxo
                    </button>
                </div>
            )}
        </div>
    );
}
