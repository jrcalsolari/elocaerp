import FilterScopeSelect from '@/Components/Automation/FilterScopeSelect';
import FilterRows from '@/Components/Filters/FilterRows';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { FILTER_PRESETS } from '@/config/flowNodeCatalog';
import { describeFilterConfig } from '@/config/automationLabels';
import { scopeLabel } from '@/utils/automationFilterScopes';
import { router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const TABS = [
    { id: 'preset', label: 'Atalhos', hint: 'Prontos e seus atalhos salvos' },
    { id: 'visual', label: 'Campos', hint: 'Monte com campo, operador e valor' },
    { id: 'api', label: 'API externa', hint: 'Consulta HTTP e critérios na resposta' },
];

export default function FlowConditionEditor({
    node,
    flowConditionSchema,
    filterShortcuts = [],
    filterScopeOptions = [],
    connectionActions = [],
    onChange,
    showBranchHint = true,
}) {
    const condition = node?.condition ?? { mode: 'preset', tql: '', scope: 'commercial_document' };
    const filter = node?.filter ?? {};
    const initialTab =
        condition.mode === 'api'
            ? 'api'
            : condition.mode === 'visual' || (condition.tql && condition.mode !== 'preset')
              ? 'visual'
              : 'preset';
    const [tab, setTab] = useState(initialTab);

    const scope = condition.scope ?? 'commercial_document';
    const activeScope =
        flowConditionSchema?.[scope] ?? flowConditionSchema?.commercial_document ?? {};

    const schema = useMemo(
        () => activeScope?.tqlSchema ?? { conditionFields: [], operators: {}, values: {} },
        [activeScope?.tqlSchema],
    );
    const fieldLabels = activeScope?.fieldLabels ?? {};

    const patchNode = (patch) => {
        onChange(patch);
    };

    const patchConditionScope = (nextScope) => {
        patchNode({
            condition: {
                ...condition,
                scope: nextScope,
                tql: nextScope === scope ? condition.tql : '',
                shortcut_id: nextScope === scope ? condition.shortcut_id : null,
            },
            filter: nextScope === scope ? filter : {},
        });
        if (nextScope !== scope && tab !== 'preset') {
            setTab('visual');
        }
    };

    const presetMatch = condition.preset_match === 'all' ? 'all' : 'any';

    const isPresetActive = (preset) =>
        Object.entries(preset.config).every(([key, value]) => filter?.[key] == value);

    const selectedPresetCount =
        FILTER_PRESETS.filter((preset) => isPresetActive(preset)).length +
        (condition.shortcut_id ? 1 : 0);

    const togglePreset = (preset) => {
        if (condition.shortcut_id) {
            patchNode({
                filter: {},
                condition: { mode: 'preset', scope: condition.scope ?? 'commercial_document', preset_match: presetMatch },
            });
        }

        const nextFilter = { ...filter };
        const active = isPresetActive(preset);

        if (active) {
            Object.keys(preset.config).forEach((key) => {
                delete nextFilter[key];
            });
        } else {
            Object.assign(nextFilter, preset.config);
        }

        patchNode({
            filter: nextFilter,
            condition: {
                ...condition,
                mode: 'preset',
                tql: '',
                shortcut_id: null,
                scope: condition.scope ?? 'commercial_document',
                preset_match: presetMatch,
            },
        });
        setTab('preset');
    };

    const toggleCustomShortcut = (shortcut) => {
        const active = condition.shortcut_id === shortcut.id;

        if (active) {
            patchNode({
                filter: {},
                condition: {
                    mode: 'preset',
                    scope: condition.scope ?? 'commercial_document',
                    preset_match: presetMatch,
                    tql: '',
                    shortcut_id: null,
                },
            });

            return;
        }

        patchNode({
            filter: shortcut.filter ?? {},
            condition: {
                mode: shortcut.kind === 'fields' ? 'visual' : 'preset',
                tql: shortcut.tql ?? '',
                scope: shortcut.scope,
                shortcut_id: shortcut.id,
                preset_match: shortcut.preset_match ?? 'any',
            },
        });
        setTab('preset');
    };

    const setPresetMatch = (next) => {
        patchNode({
            condition: {
                ...condition,
                preset_match: next === 'all' ? 'all' : 'any',
            },
        });
    };

    const onTqlVisualChange = (tql) => {
        patchNode({
            filter: {},
            condition: {
                mode: 'visual',
                tql,
                scope,
                shortcut_id: null,
            },
        });
    };

    const shortcutsById = useMemo(
        () => Object.fromEntries(filterShortcuts.map((s) => [s.id, s])),
        [filterShortcuts],
    );

    const summary =
        condition.shortcut_id && shortcutsById[condition.shortcut_id]
            ? `Atalho: ${shortcutsById[condition.shortcut_id].name}`
            : condition.tql?.trim()
              ? `Filtro por campos (${scopeLabel(flowConditionSchema, scope)})`
              : describeFilterConfig({ mode: 'preset', preset_match: presetMatch, ...filter });

    return (
        <div className="min-w-0 space-y-3">
            <nav className="flex flex-wrap gap-1 rounded-xl bg-gray-100 p-1 dark:bg-gray-800">
                {TABS.map((item) => (
                    <button
                        key={item.id}
                        type="button"
                        title={item.hint}
                        className={`rounded-lg px-3 py-1.5 text-xs font-medium ${
                            tab === item.id
                                ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-900 dark:text-white'
                                : 'text-gray-600 hover:text-gray-900 dark:text-gray-400'
                        }`}
                        onClick={() => setTab(item.id)}
                    >
                        {item.label}
                    </button>
                ))}
            </nav>

            {(tab === 'visual' || tab === 'preset') && (
                <FilterScopeSelect
                    className="mb-1"
                    flowConditionSchema={flowConditionSchema}
                    filterScopeOptions={filterScopeOptions}
                    value={scope}
                    onChange={patchConditionScope}
                />
            )}

            {tab === 'preset' && (
                <div className="space-y-2">
                    {selectedPresetCount >= 2 ? (
                        <div className="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-gray-50/80 px-3 py-2 dark:border-gray-700 dark:bg-gray-800/40">
                            <span className="text-[11px] font-medium text-gray-600 dark:text-gray-300">Combinar critérios:</span>
                            <div className="flex gap-1 rounded-lg bg-gray-100 p-0.5 dark:bg-gray-900">
                                <button
                                    type="button"
                                    className={`rounded-md px-2.5 py-1 text-[11px] font-semibold ${
                                        presetMatch === 'any'
                                            ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-800 dark:text-white'
                                            : 'text-gray-500 hover:text-gray-800 dark:text-gray-400'
                                    }`}
                                    onClick={() => setPresetMatch('any')}
                                >
                                    Qualquer (OU)
                                </button>
                                <button
                                    type="button"
                                    className={`rounded-md px-2.5 py-1 text-[11px] font-semibold ${
                                        presetMatch === 'all'
                                            ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-800 dark:text-white'
                                            : 'text-gray-500 hover:text-gray-800 dark:text-gray-400'
                                    }`}
                                    onClick={() => setPresetMatch('all')}
                                >
                                    Todas (E)
                                </button>
                            </div>
                        </div>
                    ) : (
                        <p className="text-[11px] text-gray-500 dark:text-gray-400">
                            Marque atalhos do sistema ou os que você salvou no construtor.
                        </p>
                    )}

                    {filterShortcuts.length > 0 && (
                        <div className="space-y-1.5">
                            <p className="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Meus atalhos</p>
                            <div className="grid min-w-0 gap-2 sm:grid-cols-2">
                                {filterShortcuts.map((shortcut) => {
                                    const active = condition.shortcut_id === shortcut.id;

                                    return (
                                        <label
                                            key={shortcut.id}
                                            className={`flex cursor-pointer gap-2 rounded-xl border px-3 py-2 text-xs ${
                                                active
                                                    ? 'border-violet-400 bg-violet-50 dark:border-violet-700 dark:bg-violet-950/40'
                                                    : 'border-gray-200 dark:border-gray-700'
                                            }`}
                                        >
                                            <input
                                                type="checkbox"
                                                className="mt-0.5 rounded border-gray-300 text-violet-600 focus:ring-violet-500"
                                                checked={active}
                                                onChange={() => toggleCustomShortcut(shortcut)}
                                            />
                                            <span>
                                                <span className="font-medium text-gray-900 dark:text-white">{shortcut.name}</span>
                                                {shortcut.description && (
                                                    <span className="block text-gray-500">{shortcut.description}</span>
                                                )}
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    <p className="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Atalhos do sistema</p>
                    <div className="grid min-w-0 gap-2 sm:grid-cols-2">
                        {FILTER_PRESETS.map((preset) => {
                            const active = isPresetActive(preset) && !condition.shortcut_id;

                            return (
                                <label
                                    key={preset.id}
                                    className={`flex cursor-pointer gap-2 rounded-xl border px-3 py-2 text-xs ${
                                        active
                                            ? 'border-sky-400 bg-sky-50 dark:border-sky-700 dark:bg-sky-950/40'
                                            : 'border-gray-200 dark:border-gray-700'
                                    }`}
                                >
                                    <input
                                        type="checkbox"
                                        className="mt-0.5 rounded border-gray-300 text-sky-600 focus:ring-sky-500"
                                        checked={active}
                                        onChange={() => togglePreset(preset)}
                                    />
                                    <span>
                                        <span className="font-medium text-gray-900 dark:text-white">{preset.label}</span>
                                        <span className="block text-gray-500">{preset.description}</span>
                                    </span>
                                </label>
                            );
                        })}
                        {filter?.rental_ending_days != null && !condition.shortcut_id && (
                            <div className="col-span-full mt-2 rounded-xl border border-sky-200 bg-sky-50/50 p-3 dark:border-sky-800 dark:bg-sky-950/30">
                                <InputLabel value="Dias até o fim da locação" />
                                <input
                                    type="number"
                                    min={1}
                                    max={90}
                                    className="mt-1 w-24 rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-900"
                                    value={filter.rental_ending_days ?? 7}
                                    onChange={(e) => {
                                        const days = Math.max(1, Math.min(90, Number(e.target.value) || 1));
                                        patchNode({
                                            filter: { ...filter, rental_ending_days: days },
                                            condition: {
                                                ...condition,
                                                mode: 'preset',
                                                tql: '',
                                                shortcut_id: null,
                                                scope: condition.scope ?? 'commercial_document',
                                                preset_match: presetMatch,
                                            },
                                        });
                                    }}
                                />
                            </div>
                        )}
                    </div>
                </div>
            )}

            {tab === 'api' && (
                <MotionPanel className="space-y-3 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                    <InputLabel value="Ação de consulta (GET)" />
                    <select
                        className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        value={condition.connection_action_id ?? ''}
                        onChange={(e) => {
                            const connection_action_id = e.target.value || null;
                            patchNode({
                                filter: {},
                                condition: {
                                    mode: 'api',
                                    connection_action_id,
                                    assertions: condition.assertions ?? [{ path: 'data.ok', op: 'eq', value: true }],
                                    on_error: condition.on_error ?? 'fail',
                                },
                            });
                        }}
                    >
                        <option value="">Escolher ação…</option>
                        {connectionActions
                            .filter((action) => !action.purpose || action.purpose === 'query')
                            .map((action) => (
                                <option key={action.id} value={action.id}>
                                    {action.label}
                                </option>
                            ))}
                    </select>
                    <p className="text-[11px] text-gray-500 dark:text-gray-400">
                        Cadastre ações de consulta em Conexões. Os critérios na resposta são avaliados no backend.
                    </p>
                    <InputLabel value="Se a API falhar" />
                    <select
                        className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        value={condition.on_error ?? 'fail'}
                        onChange={(e) =>
                            patchNode({
                                condition: { ...condition, mode: 'api', on_error: e.target.value },
                            })
                        }
                    >
                        <option value="fail">Considerar condição falsa</option>
                        <option value="branch_no">Seguir ramo Não</option>
                        <option value="skip_flow">Abortar o fluxo</option>
                    </select>
                </MotionPanel>
            )}

            {tab === 'visual' && (
                <MotionPanel className="space-y-3 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                    {schema?.conditionFields?.length ? (
                        <FilterRows
                            schema={schema}
                            fieldLabels={fieldLabels}
                            value={condition.tql ?? ''}
                            onChange={onTqlVisualChange}
                        />
                    ) : (
                        <p className="text-xs text-gray-500">Carregando campos…</p>
                    )}
                    <SaveFieldShortcut scope={scope} tql={condition.tql ?? ''} disabled={!condition.tql?.trim()} />
                </MotionPanel>
            )}

            {summary && summary !== 'Sem filtro — roda sempre que o gatilho disparar' && (
                <p className="rounded-lg bg-sky-50 px-2 py-1.5 text-[11px] text-sky-900 dark:bg-sky-950/40 dark:text-sky-100">{summary}</p>
            )}

            {showBranchHint && (
                <p className="text-[11px] text-gray-500 dark:text-gray-400">
                    Use os ramos <strong>Sim</strong> e <strong>Não</strong> ao lado para definir o que acontece em cada caso.
                </p>
            )}
        </div>
    );
}

function SaveFieldShortcut({ scope, tql, disabled }) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: '',
        description: '',
        scope,
        kind: 'fields',
        tql,
        preset_match: 'any',
    });

    const submit = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, scope, tql, kind: 'fields' }));
        form.post(route('automation.filter-shortcuts.store'), {
            preserveScroll: true,
            only: ['filterShortcuts', 'flash'],
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    if (!open) {
        return (
            <button
                type="button"
                disabled={disabled}
                onClick={() => setOpen(true)}
                className="text-xs font-medium text-indigo-600 hover:text-indigo-500 disabled:opacity-40 dark:text-indigo-400"
            >
                Salvar este filtro como atalho
            </button>
        );
    }

    return (
        <form onSubmit={submit} className="rounded-lg border border-indigo-200 bg-indigo-50/50 p-3 dark:border-indigo-900 dark:bg-indigo-950/30">
            <InputLabel value="Nome do atalho" />
            <TextInput
                className="mt-1 w-full text-sm"
                value={form.data.name}
                onChange={(e) => form.setData('name', e.target.value)}
                hasError={Boolean(form.errors.name)}
            />
            <InputError message={form.errors.name} className="mt-1" />
            <div className="mt-2 flex gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                >
                    Salvar
                </button>
                <button type="button" onClick={() => setOpen(false)} className="text-xs text-gray-500">
                    Cancelar
                </button>
            </div>
        </form>
    );
}

function MotionPanel({ children, className = '' }) {
    return <div className={className}>{children}</div>;
}
