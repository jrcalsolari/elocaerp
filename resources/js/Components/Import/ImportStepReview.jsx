import Icon from '@/Components/Icon';
import ImportProgress from '@/Components/Import/ImportProgress';
import { openExport } from '@/utils/openExport';
import { useMemo, useState } from 'react';

const POLICIES = [
    { value: 'create', label: 'Criar', icon: 'plus', hint: 'Cadastra o que não existir' },
    { value: 'error', label: 'Tratar como erro', icon: 'circle-xmark', hint: 'A linha não é importada' },
    { value: 'null', label: 'Deixar vazio', icon: 'eraser', hint: 'Importa a linha sem o vínculo' },
];

function number(value) {
    return Number(value ?? 0).toLocaleString('pt-BR');
}

function SummaryCard({ icon, label, value, tone = 'gray', detail = null }) {
    const tones = {
        gray: 'bg-gray-50 text-gray-600 dark:bg-gray-900 dark:text-gray-300',
        emerald: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300',
        sky: 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-300',
        violet: 'bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-300',
        red: 'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-300',
    };

    return (
        <div className="flex items-center gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
            <div className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-lg ${tones[tone]}`}>
                <Icon name={icon} />
            </div>
            <div className="min-w-0">
                <div className="text-2xl font-semibold tabular-nums text-gray-900 dark:text-gray-100">{number(value)}</div>
                <div className="truncate text-xs text-gray-500 dark:text-gray-400">{label}{detail ? ` · ${detail}` : ''}</div>
            </div>
        </div>
    );
}

/**
 * Andamento de uma etapa na fila (simulação ou gravação), com o progresso em tempo real.
 */
export function ImportRunningPanel({ title, description, progress, tone = 'indigo' }) {
    return (
        <div className="mx-auto flex max-w-xl flex-col items-center py-16 text-center">
            <div className={`mb-6 flex h-16 w-16 items-center justify-center rounded-2xl text-2xl ${tone === 'emerald' ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10' : 'bg-indigo-50 text-indigo-600 dark:bg-indigo-500/10'}`}>
                <Icon name={tone === 'emerald' ? 'database' : 'flask'} className="animate-pulse" />
            </div>
            <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{title}</h3>
            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">{description}</p>
            <div className="mt-6 w-full">
                <ImportProgress
                    value={progress.total ? progress.processed : null}
                    max={progress.total}
                    tone={tone}
                    label={progress.total ? `${number(progress.processed)} de ${number(progress.total)} linhas` : progress.message}
                />
            </div>
        </div>
    );
}

/**
 * Etapa 3: resultado da simulação. Mostra o que seria criado/alterado, os valores de relacionamento que não
 * existem (com a escolha do que fazer com eles) e cada erro por linha e coluna. Nada foi gravado ainda.
 */
export default function ImportStepReview({ run, draft, setDraft, policiesDirty, onResimulate, busy }) {
    const [columnFilter, setColumnFilter] = useState('');
    const [search, setSearch] = useState('');
    const summary = run.summary ?? {};
    const unresolved = summary.unresolved ?? [];
    const errors = run.errors ?? [];

    const errorColumns = useMemo(() => {
        const counts = {};
        errors.forEach((error) => {
            const key = error.column !== '—' ? error.column : error.field;
            counts[key] = (counts[key] ?? 0) + 1;
        });

        return Object.entries(counts).sort((left, right) => right[1] - left[1]);
    }, [errors]);

    const visibleErrors = errors.filter((error) => {
        const key = error.column !== '—' ? error.column : error.field;
        const term = search.trim().toLowerCase();

        return (!columnFilter || key === columnFilter)
            && (!term || `${error.value} ${error.message} ${error.row}`.toLowerCase().includes(term));
    });

    const relatedCreated = (summary.related ?? []).reduce((total, item) => total + item.count, 0);
    const failed = run.phase === 'failed';

    return (
        <div className="space-y-6">
            {failed ? (
                <div className="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
                    <Icon name="circle-exclamation" className="mt-0.5" />
                    <div>
                        <div className="font-semibold">A importação foi interrompida e nada foi gravado</div>
                        <div>{run.message}</div>
                    </div>
                </div>
            ) : run.error_count > 0 ? (
                <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                    <Icon name="triangle-exclamation" className="mt-0.5 text-amber-500" />
                    <div>
                        <div className="font-semibold">{number(run.error_count)} {run.error_count === 1 ? 'problema encontrado' : 'problemas encontrados'}. Nada foi gravado.</div>
                        <div>A importação é tudo ou nada: corrija o arquivo ou ajuste o de/para e simule de novo.</div>
                    </div>
                </div>
            ) : (
                <div className="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-100">
                    <Icon name="circle-check" className="mt-0.5 text-emerald-500" />
                    <div>
                        <div className="font-semibold">Simulação concluída sem erros</div>
                        <div>Tudo pronto. Ao importar, todas as linhas são gravadas de uma só vez.</div>
                    </div>
                </div>
            )}

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <SummaryCard icon="table-list" label="linhas lidas" value={summary.processed ?? run.total_rows} />
                <SummaryCard icon="plus" label={`${run.entity.label.toLowerCase()} novos`} value={summary.created} tone="emerald" />
                <SummaryCard icon="pen" label="atualizados" value={summary.updated} tone="sky" />
                {relatedCreated > 0 ? (
                    <SummaryCard icon="link" label="relacionados a criar" value={relatedCreated} tone="violet" detail={(summary.related ?? []).map((item) => item.entity_label).join(', ')} />
                ) : (
                    <SummaryCard icon="triangle-exclamation" label="com problema" value={run.error_count} tone={run.error_count ? 'red' : 'gray'} />
                )}
            </div>

            {unresolved.length > 0 ? (
                <section>
                    <div className="mb-3 flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100">Valores que não existem nos cadastros relacionados</h3>
                            <p className="text-sm text-gray-500 dark:text-gray-400">Escolha o que fazer em cada relacionamento.</p>
                        </div>
                        {policiesDirty ? (
                            <button
                                type="button"
                                onClick={onResimulate}
                                disabled={busy}
                                className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50"
                            >
                                <Icon name="rotate" className={busy ? 'animate-spin' : ''} />
                                Simular de novo
                            </button>
                        ) : null}
                    </div>
                    <div className="grid gap-3 lg:grid-cols-2">
                        {unresolved.map((item) => {
                            const current = draft.fkPolicies[item.field] ?? item.policy;

                            return (
                                <div key={item.field} className="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="font-medium text-gray-900 dark:text-gray-100">{item.label}</div>
                                            <div className="text-xs text-gray-500 dark:text-gray-400">
                                                {number(item.distinct)} {item.distinct === 1 ? 'valor não encontrado' : 'valores não encontrados'} em {item.entity_label.toLowerCase()} · {number(item.rows)} {item.rows === 1 ? 'linha' : 'linhas'}
                                            </div>
                                        </div>
                                        <Icon name="link-slash" className="text-gray-300" />
                                    </div>
                                    <div className="mt-3 flex flex-wrap gap-1.5">
                                        {item.values.map((value) => (
                                            <span key={value} className="max-w-[16rem] truncate rounded-md bg-gray-100 px-2 py-0.5 text-xs text-gray-700 dark:bg-gray-800 dark:text-gray-200" title={value}>{value}</span>
                                        ))}
                                        {item.distinct > item.values.length ? <span className="px-1 text-xs text-gray-400">+{number(item.distinct - item.values.length)}</span> : null}
                                    </div>
                                    <div className="mt-4 grid grid-cols-3 gap-1 rounded-lg bg-gray-100 p-1 dark:bg-gray-800" role="radiogroup" aria-label={`O que fazer com ${item.label}`}>
                                        {POLICIES.map((policy) => {
                                            const unavailable = (policy.value === 'create' && !item.creatable) || (policy.value === 'null' && item.required);
                                            const active = current === policy.value;

                                            return (
                                                <button
                                                    key={policy.value}
                                                    type="button"
                                                    role="radio"
                                                    aria-checked={active}
                                                    disabled={unavailable || busy}
                                                    title={unavailable ? (policy.value === 'create' ? item.reason || 'Este cadastro não pode ser criado automaticamente.' : 'Campo obrigatório.') : policy.hint}
                                                    onClick={() => setDraft((draftState) => ({ ...draftState, fkPolicies: { ...draftState.fkPolicies, [item.field]: policy.value } }))}
                                                    className={`flex items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-xs font-medium transition ${
                                                        active
                                                            ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-950 dark:text-gray-100'
                                                            : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'
                                                    } disabled:cursor-not-allowed disabled:opacity-40`}
                                                >
                                                    <Icon name={policy.icon} />
                                                    {policy.label}
                                                </button>
                                            );
                                        })}
                                    </div>
                                    {!item.creatable && item.reason ? (
                                        <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">{item.reason}</p>
                                    ) : null}
                                </div>
                            );
                        })}
                    </div>
                </section>
            ) : null}

            {errors.length > 0 ? (
                <section>
                    <div className="mb-3 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100">Problemas por linha</h3>
                            <p className="text-sm text-gray-500 dark:text-gray-400">
                                {run.error_count > errors.length ? `Mostrando os primeiros ${number(errors.length)} de ${number(run.error_count)}. ` : ''}
                                O relatório completo traz todos.
                            </p>
                        </div>
                        <button
                            type="button"
                            className="inline-flex items-center gap-2 rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-900"
                            onClick={() => openExport(route('imports.errors', run.id))}
                        >
                            <Icon name="file-excel" className="text-green-600" />
                            Baixar relatório de erros
                        </button>
                    </div>

                    <div className="mb-3 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setColumnFilter('')}
                            className={`rounded-full px-3 py-1 text-xs font-medium ${!columnFilter ? 'bg-gray-900 text-white dark:bg-gray-100 dark:text-gray-900' : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300'}`}
                        >
                            Todos · {number(errors.length)}
                        </button>
                        {errorColumns.map(([column, count]) => (
                            <button
                                key={column}
                                type="button"
                                onClick={() => setColumnFilter(column === columnFilter ? '' : column)}
                                className={`rounded-full px-3 py-1 text-xs font-medium ${columnFilter === column ? 'bg-gray-900 text-white dark:bg-gray-100 dark:text-gray-900' : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300'}`}
                            >
                                {column} · {number(count)}
                            </button>
                        ))}
                        <div className="relative ml-auto">
                            <Icon name="magnifying-glass" className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs text-gray-400" />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Buscar nos erros"
                                className="w-56 rounded-lg border-gray-300 py-1.5 pl-7 text-sm dark:border-gray-700 dark:bg-gray-900"
                            />
                        </div>
                    </div>

                    <div className="max-h-[28rem] overflow-auto rounded-xl border border-gray-200 dark:border-gray-800">
                        <table className="min-w-full text-sm">
                            <thead className="sticky top-0 bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:bg-gray-900">
                                <tr>
                                    <th className="w-20 px-4 py-2">Linha</th>
                                    <th className="px-4 py-2">Coluna</th>
                                    <th className="px-4 py-2">Valor</th>
                                    <th className="px-4 py-2">Problema</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                {visibleErrors.map((error, index) => (
                                    <tr key={`${error.row}-${error.column}-${index}`} className="align-top">
                                        <td className="px-4 py-2 font-mono text-xs tabular-nums text-gray-500">{error.row}</td>
                                        <td className="px-4 py-2 text-gray-900 dark:text-gray-100">
                                            {error.column !== '—' ? error.column : <span className="text-gray-500">{error.field}</span>}
                                            {error.column !== '—' && error.field && error.field !== error.column ? (
                                                <div className="text-xs text-gray-500">{error.field}</div>
                                            ) : null}
                                        </td>
                                        <td className="max-w-[14rem] truncate px-4 py-2 font-mono text-xs text-gray-600 dark:text-gray-300" title={error.value}>
                                            {error.value || <span className="italic text-gray-400">vazio</span>}
                                        </td>
                                        <td className="px-4 py-2 text-red-700 dark:text-red-300">{error.message}</td>
                                    </tr>
                                ))}
                                {visibleErrors.length === 0 ? (
                                    <tr><td colSpan={4} className="px-4 py-6 text-center text-sm text-gray-500">Nenhum erro com esse filtro.</td></tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                </section>
            ) : null}
        </div>
    );
}
