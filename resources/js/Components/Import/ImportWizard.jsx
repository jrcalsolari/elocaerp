import FullscreenModal from '@/Components/FullscreenModal';
import Icon from '@/Components/Icon';
import ImportStepFile from '@/Components/Import/ImportStepFile';
import ImportStepMapping from '@/Components/Import/ImportStepMapping';
import ImportStepReview, { ImportRunningPanel } from '@/Components/Import/ImportStepReview';
import useImportRun from '@/hooks/useImportRun';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const STEPS = [
    { key: 'file', label: 'Arquivo', description: 'Excel, CSV ou JSON' },
    { key: 'mapping', label: 'De/para', description: 'Colunas → campos' },
    { key: 'review', label: 'Simulação', description: 'Confira antes de gravar' },
    { key: 'importing', label: 'Importação', description: 'Tudo de uma vez' },
    { key: 'done', label: 'Concluído', description: 'Resumo final' },
];

function number(value) {
    return Number(value ?? 0).toLocaleString('pt-BR');
}

function draftFromRun(run) {
    return {
        sheet: run?.sheet ?? null,
        headerRow: run?.header_row ?? 1,
        columnMap: { ...(run?.column_map ?? {}) },
        mode: run?.options?.mode ?? 'create_only',
        matchKey: run?.options?.match_key ?? null,
        fkPolicies: { ...(run?.options?.fk_policies ?? {}) },
    };
}

function stepForRun(run, editingMapping) {
    if (!run || run.phase === 'analyzing' || (run.phase === 'failed' && !run.headers?.length)) {
        return 'file';
    }

    if (run.phase === 'mapping' || editingMapping) {
        return 'mapping';
    }

    if (run.phase === 'importing') {
        return 'importing';
    }

    if (run.phase === 'completed') {
        return 'done';
    }

    return 'review';
}

function StepRail({ current }) {
    const currentIndex = STEPS.findIndex((step) => step.key === current);

    return (
        <ol className="space-y-1">
            {STEPS.map((step, index) => {
                const done = index < currentIndex;
                const active = index === currentIndex;

                return (
                    <li key={step.key} className="relative flex gap-3 pb-5 last:pb-0">
                        {index < STEPS.length - 1 ? (
                            <span className={`absolute left-[0.9375rem] top-8 h-[calc(100%-1.75rem)] w-px ${done ? 'bg-indigo-500' : 'bg-gray-200 dark:bg-gray-800'}`} />
                        ) : null}
                        <span
                            className={`relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold transition ${
                                done
                                    ? 'bg-indigo-600 text-white'
                                    : active
                                        ? 'bg-white text-indigo-600 ring-2 ring-indigo-600 dark:bg-gray-950'
                                        : 'bg-gray-100 text-gray-400 dark:bg-gray-800'
                            }`}
                        >
                            {done ? <Icon name="check" /> : index + 1}
                        </span>
                        <span className="pt-1">
                            <span className={`block text-sm font-medium ${active ? 'text-gray-900 dark:text-gray-100' : done ? 'text-gray-700 dark:text-gray-300' : 'text-gray-400'}`}>{step.label}</span>
                            <span className="block text-xs text-gray-400">{step.description}</span>
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

function DoneStep({ run }) {
    const summary = run.summary ?? {};

    return (
        <div className="mx-auto flex max-w-xl flex-col items-center py-12 text-center">
            <div className="mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50 text-3xl text-emerald-500 dark:bg-emerald-500/10">
                <Icon name="circle-check" />
            </div>
            <h3 className="text-xl font-semibold text-gray-900 dark:text-gray-100">Importação concluída</h3>
            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">{run.file?.name} foi importado em {run.entity.label.toLowerCase()}.</p>

            <dl className="mt-8 grid w-full grid-cols-3 divide-x divide-gray-200 rounded-xl border border-gray-200 dark:divide-gray-800 dark:border-gray-800">
                {[
                    ['Criados', summary.created, 'text-emerald-600'],
                    ['Atualizados', summary.updated, 'text-sky-600'],
                    ['Relacionados criados', (summary.related ?? []).reduce((total, item) => total + item.count, 0), 'text-violet-600'],
                ].map(([label, value, color]) => (
                    <div key={label} className="px-4 py-5">
                        <dt className="text-xs text-gray-500 dark:text-gray-400">{label}</dt>
                        <dd className={`mt-1 text-2xl font-semibold tabular-nums ${color}`}>{number(value)}</dd>
                    </div>
                ))}
            </dl>

            {(summary.related ?? []).length > 0 ? (
                <ul className="mt-4 w-full space-y-1 text-left text-sm text-gray-600 dark:text-gray-300">
                    {summary.related.map((item) => (
                        <li key={item.field} className="flex items-center gap-2">
                            <Icon name="link" className="text-violet-500" />
                            {number(item.count)} {item.count === 1 ? 'novo registro' : 'novos registros'} em {item.entity_label.toLowerCase()}
                        </li>
                    ))}
                </ul>
            ) : null}
        </div>
    );
}

/**
 * Assistente de importação de um cadastro: arquivo → de/para → simulação → importação.
 * Fechar a janela não perde nada: ao reabrir, continua de onde parou (inclusive com uma etapa rodando).
 *
 * @param {{ show: boolean, onClose: Function, config: { entity: string, label: string, singular: string } }} props
 */
export default function ImportWizard({ show, onClose, config }) {
    const state = useImportRun(config.entity);
    const { run, busy, error, setError, running, progress } = state;
    const [draft, setDraft] = useState(() => draftFromRun(null));
    const [editingMapping, setEditingMapping] = useState(false);

    const syncKey = run ? `${run.id}:${run.phase}:${run.sheet}:${run.header_row}:${JSON.stringify(run.options ?? {})}` : 'none';

    useEffect(() => {
        setDraft(draftFromRun(run));
        setEditingMapping(false);
        // Só ressincroniza quando o servidor devolve um novo estado do run.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [syncKey]);

    const step = stepForRun(run, editingMapping);
    const mappedCount = run ? run.headers.filter((header) => draft.columnMap[header]).length : 0;
    const matchKeyReady = draft.mode === 'create_only' || (draft.matchKey && Object.values(draft.columnMap).includes(draft.matchKey));

    const policiesDirty = useMemo(() => {
        if (!run) {
            return false;
        }

        const saved = run.options?.fk_policies ?? {};

        return (run.summary?.unresolved ?? []).some((item) => (draft.fkPolicies[item.field] ?? item.policy) !== (saved[item.field] ?? item.policy));
    }, [draft.fkPolicies, run]);

    const configure = (overrides = {}) => {
        const next = { ...draft, ...overrides };

        return state.configure({
            sheet: next.sheet,
            header_row: next.headerRow,
            column_map: next.columnMap,
            options: {
                mode: next.mode,
                match_key: next.mode === 'create_only' ? null : next.matchKey,
                fk_policies: next.fkPolicies,
            },
        });
    };

    const discard = async () => {
        await state.discard();
        setEditingMapping(false);
    };

    const finish = () => {
        state.reset();
        onClose();
        router.reload();
    };

    const close = () => {
        if (run?.phase === 'completed') {
            finish();

            return;
        }

        onClose();
    };

    const toImport = (run?.summary?.created ?? 0) + (run?.summary?.updated ?? 0);

    let footer = null;

    if (step === 'mapping') {
        footer = (
            <>
                <button type="button" className="text-sm font-medium text-gray-500 hover:text-red-600" onClick={discard} disabled={busy}>
                    Descartar arquivo
                </button>
                <div className="flex items-center gap-3">
                    {editingMapping ? (
                        <button type="button" className="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800" onClick={() => { setDraft(draftFromRun(run)); setEditingMapping(false); }}>
                            Voltar à simulação
                        </button>
                    ) : null}
                    <button
                        type="button"
                        className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white shadow-sm shadow-indigo-500/20 hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-40"
                        disabled={busy || mappedCount === 0 || !matchKeyReady}
                        title={mappedCount === 0 ? 'Ligue ao menos uma coluna a um campo.' : !matchKeyReady ? 'Ligue uma coluna ao campo usado para identificar os registros.' : undefined}
                        onClick={() => configure()}
                    >
                        <Icon name="flask" />
                        Simular importação
                    </button>
                </div>
            </>
        );
    } else if (step === 'review' && !running) {
        footer = (
            <>
                <div className="flex items-center gap-4">
                    <button type="button" className="inline-flex items-center gap-2 text-sm font-medium text-gray-600 hover:text-gray-900 dark:text-gray-300" onClick={() => setEditingMapping(true)} disabled={busy}>
                        <Icon name="arrow-left" />
                        Ajustar de/para
                    </button>
                    <button type="button" className="text-sm font-medium text-gray-500 hover:text-red-600" onClick={discard} disabled={busy}>
                        Descartar
                    </button>
                </div>
                {policiesDirty || run.phase === 'failed' ? (
                    <button
                        type="button"
                        className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-40"
                        disabled={busy}
                        onClick={() => configure()}
                    >
                        <Icon name="rotate" />
                        Simular de novo
                    </button>
                ) : (
                    <button
                        type="button"
                        className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-5 py-2 text-sm font-semibold text-white shadow-sm shadow-emerald-500/20 hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-40"
                        disabled={busy || !run.can_commit}
                        title={!run.can_commit ? 'Resolva os problemas apontados para liberar a importação.' : undefined}
                        onClick={() => state.commit()}
                    >
                        <Icon name="database" />
                        {run.can_commit ? `Importar ${number(toImport)} ${toImport === 1 ? 'registro' : 'registros'}` : 'Importar'}
                    </button>
                )}
            </>
        );
    } else if (step === 'done') {
        footer = (
            <>
                <button type="button" className="text-sm font-medium text-gray-600 hover:text-gray-900 dark:text-gray-300" onClick={() => state.reset()}>
                    Importar outro arquivo
                </button>
                <button type="button" className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500" onClick={finish}>
                    Ver {config.label.toLowerCase()}
                    <Icon name="arrow-right" />
                </button>
            </>
        );
    }

    return (
        <FullscreenModal show={show} onClose={close} zIndex={220}>
            <header className="flex items-center justify-between gap-4 border-b border-gray-200 px-6 py-4 dark:border-gray-800">
                <div className="flex min-w-0 items-center gap-3">
                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-500/10">
                        <Icon name="file-import" />
                    </div>
                    <div className="min-w-0">
                        <h2 className="truncate text-lg font-semibold text-gray-900 dark:text-gray-100">Importar {config.label.toLowerCase()}</h2>
                        <p className="truncate text-xs text-gray-500 dark:text-gray-400">
                            {run?.file?.name ?? 'Planilha Excel, CSV ou JSON'}
                            {running ? ' · você pode fechar esta janela, o processamento continua' : ''}
                        </p>
                    </div>
                </div>
                <button type="button" onClick={close} className="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-800" aria-label="Fechar">
                    <Icon name="xmark" className="text-lg" />
                </button>
            </header>

            <div className="flex min-h-0 flex-1">
                <aside className="hidden w-64 shrink-0 border-r border-gray-200 px-6 py-8 md:block dark:border-gray-800">
                    <StepRail current={step} />
                    <div className="mt-10 rounded-xl bg-gray-50 p-4 text-xs leading-relaxed text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                        <Icon name="shield-halved" className="mr-1 text-indigo-500" />
                        A importação é <strong className="text-gray-700 dark:text-gray-200">tudo ou nada</strong>: se uma linha tiver erro, nada é gravado.
                    </div>
                </aside>

                <main className="min-w-0 flex-1 overflow-y-auto px-6 py-6 lg:px-10">
                    {error ? (
                        <div className="mb-4 flex items-start justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
                            <span className="flex items-start gap-2"><Icon name="circle-exclamation" className="mt-0.5" />{error}</span>
                            <button type="button" onClick={() => setError(null)} aria-label="Fechar aviso"><Icon name="xmark" /></button>
                        </div>
                    ) : null}

                    {step === 'file' ? <ImportStepFile config={config} state={state} /> : null}

                    {step === 'mapping' ? (
                        <ImportStepMapping
                            run={run}
                            draft={draft}
                            setDraft={setDraft}
                            disabled={busy}
                            onReread={(change) => {
                                const overrides = {
                                    ...(change.sheet !== undefined ? { sheet: change.sheet } : {}),
                                    ...(change.headerRow !== undefined ? { headerRow: change.headerRow } : {}),
                                };
                                setDraft((current) => ({ ...current, ...overrides }));
                                configure(overrides);
                            }}
                        />
                    ) : null}

                    {step === 'review' && running ? (
                        <ImportRunningPanel
                            title="Simulando a importação…"
                            description="Cada linha passa pelas mesmas regras da tela, sem gravar nada."
                            progress={progress}
                        />
                    ) : null}

                    {step === 'review' && !running ? (
                        <ImportStepReview
                            run={run}
                            draft={draft}
                            setDraft={setDraft}
                            policiesDirty={policiesDirty}
                            onResimulate={() => configure()}
                            busy={busy}
                        />
                    ) : null}

                    {step === 'importing' ? (
                        <ImportRunningPanel
                            title="Gravando…"
                            description="Todas as linhas entram de uma vez. Se algo falhar, nada é gravado."
                            progress={progress}
                            tone="emerald"
                        />
                    ) : null}

                    {step === 'done' ? <DoneStep run={run} /> : null}
                </main>
            </div>

            {footer ? (
                <footer className="flex items-center justify-between gap-4 border-t border-gray-200 bg-white px-6 py-4 dark:border-gray-800 dark:bg-gray-950">
                    {footer}
                </footer>
            ) : null}
        </FullscreenModal>
    );
}
