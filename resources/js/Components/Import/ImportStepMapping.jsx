import Icon from '@/Components/Icon';
import ImportFieldPicker, { fieldTypeMeta } from '@/Components/Import/ImportFieldPicker';
import { ImportSourceBar } from '@/Components/Import/ImportStepFile';
import { useMemo, useState } from 'react';

const MODE_META = {
    create_only: { icon: 'plus', description: 'Toda linha vira um registro novo.' },
    upsert: { icon: 'arrows-rotate', description: 'Atualiza quem já existe e cria o resto.' },
    update_only: { icon: 'pen', description: 'Só altera registros existentes.' },
};

const CONFIDENCE_META = {
    exact: { label: 'Automático', className: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300' },
    partial: { label: 'Sugestão', className: 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300' },
    remembered: { label: 'Última importação', className: 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-500/10 dark:text-sky-300' },
};

/**
 * Etapa 2: de/para. Cada coluna do arquivo (com valores de exemplo) é ligada a um campo do cadastro.
 * Ao lado: campos obrigatórios e como tratar registros que já existem.
 */
export default function ImportStepMapping({ run, draft, setDraft, onReread, disabled }) {
    const [onlyPending, setOnlyPending] = useState(false);
    const fields = useMemo(() => (run.fields ?? []).filter((field) => field.source !== 'match'), [run.fields]);
    const fieldsByKey = useMemo(() => Object.fromEntries((run.fields ?? []).map((field) => [field.key, field])), [run.fields]);
    const confidence = run.summary?.suggestion === 'remembered' ? null : (run.summary?.confidence ?? {});
    const remembered = run.summary?.suggestion === 'remembered';

    const usedBy = useMemo(() => {
        const owners = {};
        Object.entries(draft.columnMap).forEach(([header, key]) => {
            if (key) {
                owners[key] = header;
            }
        });

        return owners;
    }, [draft.columnMap]);

    const mappedCount = run.headers.filter((header) => draft.columnMap[header]).length;
    const requiredFields = fields.filter((field) => field.required);
    const missingRequired = requiredFields.filter((field) => !usedBy[field.key]);
    const matchKeyMapped = draft.mode === 'create_only' || !draft.matchKey || Boolean(usedBy[draft.matchKey]);

    const setColumn = (header, key) => setDraft((current) => ({ ...current, columnMap: { ...current.columnMap, [header]: key } }));

    const visibleHeaders = run.headers
        .map((header, index) => ({ header, index }))
        .filter(({ header }) => !onlyPending || !draft.columnMap[header]);

    return (
        <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div className="min-w-0 space-y-4">
                <ImportSourceBar
                    run={run}
                    sheet={draft.sheet}
                    headerRow={draft.headerRow}
                    disabled={disabled}
                    onSheet={(sheet) => onReread({ sheet })}
                    onHeaderRow={(headerRow) => onReread({ headerRow })}
                />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100">Ligue as colunas do arquivo aos campos</h3>
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            {mappedCount} de {run.headers.length} colunas serão importadas
                            {remembered ? ' · usamos o de/para da sua última importação com este layout' : ''}.
                        </p>
                    </div>
                    <div className="flex items-center gap-2 text-sm">
                        <label className="flex cursor-pointer items-center gap-2 text-gray-600 dark:text-gray-300">
                            <input type="checkbox" className="rounded border-gray-300 text-indigo-600" checked={onlyPending} onChange={(event) => setOnlyPending(event.target.checked)} />
                            Só colunas sem campo
                        </label>
                        <button
                            type="button"
                            className="rounded-lg px-2 py-1 text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800"
                            onClick={() => setDraft((current) => ({ ...current, columnMap: {} }))}
                            disabled={disabled}
                        >
                            Limpar tudo
                        </button>
                    </div>
                </div>

                <div className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800">
                    <div className="hidden grid-cols-[minmax(0,1fr)_1.5rem_minmax(0,1fr)] gap-4 border-b border-gray-200 bg-gray-50 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500 md:grid dark:border-gray-800 dark:bg-gray-900">
                        <span>Coluna do arquivo</span>
                        <span />
                        <span>Campo do cadastro</span>
                    </div>
                    <ul className="divide-y divide-gray-100 dark:divide-gray-800">
                        {visibleHeaders.map(({ header, index }) => {
                            const key = draft.columnMap[header] ?? '';
                            const field = fieldsByKey[key];
                            const samples = (run.sample ?? []).map((row) => row[index]).filter((value) => value !== '' && value != null).slice(0, 3);
                            const badge = key && remembered
                                ? CONFIDENCE_META.remembered
                                : key && confidence?.[header] && run.column_map?.[header] === key
                                    ? CONFIDENCE_META[confidence[header]]
                                    : null;

                            return (
                                <li key={header} className={`grid items-center gap-3 px-4 py-3 md:grid-cols-[minmax(0,1fr)_1.5rem_minmax(0,1fr)] md:gap-4 ${key ? '' : 'bg-gray-50/60 dark:bg-gray-900/40'}`}>
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2">
                                            <span className="truncate font-medium text-gray-900 dark:text-gray-100" title={header}>{header}</span>
                                            {badge ? (
                                                <span className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset ${badge.className}`}>{badge.label}</span>
                                            ) : null}
                                        </div>
                                        <div className="mt-1 flex flex-wrap gap-1.5">
                                            {samples.length === 0 ? <span className="text-xs italic text-gray-400">sem valores nas primeiras linhas</span> : null}
                                            {samples.map((sample, sampleIndex) => (
                                                <span key={sampleIndex} className="max-w-[14rem] truncate rounded-md bg-gray-100 px-1.5 py-0.5 font-mono text-[11px] text-gray-600 dark:bg-gray-800 dark:text-gray-300" title={sample}>
                                                    {sample}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                    <Icon name="arrow-right" className={`hidden text-xs md:block ${key ? 'text-indigo-500' : 'text-gray-300'}`} />
                                    <div className="min-w-0">
                                        <ImportFieldPicker
                                            id={`import-map-${index}`}
                                            value={key}
                                            fields={fields}
                                            usedBy={usedBy}
                                            onChange={(next) => setColumn(header, next)}
                                        />
                                        {field ? (
                                            <div className="mt-1 flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                                                <Icon name={fieldTypeMeta(field).icon} />
                                                {field.reference
                                                    ? `Busca em ${field.reference.entity_label ?? 'cadastro relacionado'} pelo ID ou nome`
                                                    : fieldTypeMeta(field).label}
                                                {field.type === 'enum' && field.options?.length ? ` · ${field.options.slice(0, 4).map((option) => option.label).join(', ')}${field.options.length > 4 ? '…' : ''}` : ''}
                                            </div>
                                        ) : null}
                                    </div>
                                </li>
                            );
                        })}
                        {visibleHeaders.length === 0 ? (
                            <li className="px-4 py-8 text-center text-sm text-gray-500">Todas as colunas já têm um campo.</li>
                        ) : null}
                    </ul>
                </div>
            </div>

            <aside className="space-y-4 lg:sticky lg:top-0 lg:self-start">
                <section className="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Registros que já existem</h4>
                    <div className="mt-3 space-y-2" role="radiogroup">
                        {run.modes.map((mode) => {
                            const active = draft.mode === mode.value;

                            return (
                                <button
                                    key={mode.value}
                                    type="button"
                                    role="radio"
                                    aria-checked={active}
                                    disabled={disabled}
                                    onClick={() => setDraft((current) => ({
                                        ...current,
                                        mode: mode.value,
                                        matchKey: mode.value === 'create_only' ? null : (current.matchKey ?? run.match_keys.find((item) => usedBy[item.key])?.key ?? run.match_keys[0]?.key),
                                    }))}
                                    className={`flex w-full items-start gap-3 rounded-lg border px-3 py-2.5 text-left transition ${
                                        active
                                            ? 'border-indigo-500 bg-indigo-50 ring-1 ring-indigo-500 dark:bg-indigo-500/10'
                                            : 'border-gray-200 hover:border-gray-300 dark:border-gray-700'
                                    }`}
                                >
                                    <Icon name={MODE_META[mode.value]?.icon} className={`mt-0.5 text-sm ${active ? 'text-indigo-600' : 'text-gray-400'}`} />
                                    <span>
                                        <span className="block text-sm font-medium text-gray-900 dark:text-gray-100">{mode.label}</span>
                                        <span className="block text-xs text-gray-500 dark:text-gray-400">{MODE_META[mode.value]?.description}</span>
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    {draft.mode !== 'create_only' ? (
                        <label className="mt-4 block text-sm">
                            <span className="font-medium text-gray-700 dark:text-gray-200">Identificar pelo campo</span>
                            <select
                                className="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900"
                                value={draft.matchKey ?? ''}
                                disabled={disabled}
                                onChange={(event) => setDraft((current) => ({ ...current, matchKey: event.target.value }))}
                            >
                                {run.match_keys.map((item) => (
                                    <option key={item.key} value={item.key}>{item.label}{usedBy[item.key] ? ` — coluna “${usedBy[item.key]}”` : ''}</option>
                                ))}
                            </select>
                            {!matchKeyMapped ? (
                                <span className="mt-1 flex items-center gap-1 text-xs text-amber-600">
                                    <Icon name="triangle-exclamation" />
                                    Ligue uma coluna a este campo para identificar os registros.
                                </span>
                            ) : null}
                        </label>
                    ) : null}
                </section>

                <section className="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <div className="flex items-center justify-between">
                        <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Campos obrigatórios</h4>
                        <span className={`text-xs font-medium ${missingRequired.length ? 'text-amber-600' : 'text-emerald-600'}`}>
                            {requiredFields.length - missingRequired.length}/{requiredFields.length}
                        </span>
                    </div>
                    <ul className="mt-3 space-y-1.5 text-sm">
                        {requiredFields.length === 0 ? <li className="text-gray-500">Nenhum campo obrigatório.</li> : null}
                        {requiredFields.map((field) => (
                            <li key={field.key} className="flex items-center gap-2">
                                <Icon
                                    name={usedBy[field.key] ? 'circle-check' : 'circle'}
                                    className={usedBy[field.key] ? 'text-emerald-500' : 'text-gray-300 dark:text-gray-600'}
                                />
                                <span className={usedBy[field.key] ? 'text-gray-700 dark:text-gray-200' : 'text-gray-500'}>{field.label}</span>
                            </li>
                        ))}
                    </ul>
                    {missingRequired.length > 0 && draft.mode !== 'update_only' ? (
                        <p className="mt-3 text-xs text-gray-500 dark:text-gray-400">
                            Sem esses campos, a simulação vai apontar as linhas que não podem ser criadas.
                        </p>
                    ) : null}
                </section>
            </aside>
        </div>
    );
}
