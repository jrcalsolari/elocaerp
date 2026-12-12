import Icon from '@/Components/Icon';
import JsonTreeView, { INBOUND_DRAG_TYPE } from '@/Components/Integrations/Inbound/JsonTreeView';
import TransformPipelineEditor from '@/Components/Integrations/Inbound/TransformPipelineEditor';
import {
    collectLeaves,
    collectLists,
    FIELD_TYPE_LABELS,
    getAtPath,
    previewField,
    actionReference,
    isActionReference,
    previewValue,
    relativeToList,
    suggestSource,
} from '@/utils/inboundMapping';
import { useMemo, useState } from 'react';

const ROOT_TAB = '__root__';

/**
 * De/para visual: arraste do payload (esquerda) para os campos do destino (direita).
 * Listas do payload alimentam as tabelas filhas (itens, contatos, endereços…).
 */
export default function MappingBoard({ target, mapping, onChange, samplePayload, catalog, errors = {}, errorPrefix = '', onCapture, listening = false, actionRefs = [] }) {
    const [tab, setTab] = useState(ROOT_TAB);
    const [selected, setSelected] = useState(null);
    const [expanded, setExpanded] = useState(null);
    const [showAll, setShowAll] = useState(false);
    const [fieldQuery, setFieldQuery] = useState('');

    const fields = mapping?.fields ?? [];
    const children = mapping?.children ?? [];
    const activeChildDef = target?.children?.find((child) => child.key === tab) ?? null;
    const activeChild = children.find((child) => child.child === tab) ?? null;
    const childSample = activeChild ? firstElement(samplePayload, activeChild.source) : null;

    const mappedPaths = useMemo(() => {
        const paths = new Set();
        fields.forEach((field) => field.source && paths.add(field.source));
        children.forEach((child) => {
            paths.add(child.source);
            (child.fields ?? []).forEach((field) => {
                if (field.source) {
                    const listBase = child.source?.replace(/\[\*\]$/, '');
                    paths.add(field.source.startsWith('$root') ? `$${field.source.slice(5)}` : `${listBase}[*]${field.source.slice(1)}`);
                }
            });
        });

        return paths;
    }, [fields, children]);

    const coverage = useMemo(() => computeCoverage(target, mapping), [target, mapping]);

    if (!target) {
        return <EmptyState icon="bullseye" title="Escolha o destino" text="Na aba Geral, escolha o que este webhook vai criar." />;
    }

    const currentFields = tab === ROOT_TAB ? target.fields : activeChildDef?.fields ?? [];
    const currentMapping = tab === ROOT_TAB ? fields : activeChild?.fields ?? [];
    const scope = tab === ROOT_TAB ? samplePayload : childSample;

    const setCurrentMapping = (next) => {
        if (tab === ROOT_TAB) {
            onChange({ ...mapping, fields: next });

            return;
        }

        onChange({
            ...mapping,
            children: children.map((child) => (child.child === tab ? { ...child, fields: next } : child)),
        });
    };

    const upsertField = (name, patch) => {
        const exists = currentMapping.some((field) => field.target === name);
        const next = exists
            ? currentMapping.map((field) => (field.target === name ? { ...field, ...patch } : field))
            : [...currentMapping, { target: name, transforms: [], ...patch }];
        setCurrentMapping(next.filter((field) => field.source || (field.fixed !== undefined && field.fixed !== '') || (field.transforms ?? []).length > 0));
    };

    const removeField = (name) => setCurrentMapping(currentMapping.filter((field) => field.target !== name));

    const connectList = (childKey, listPath) => {
        const exists = children.some((child) => child.child === childKey);
        onChange({
            ...mapping,
            children: exists
                ? children.map((child) => (child.child === childKey ? { ...child, source: listPath } : child))
                : [...children, { child: childKey, source: listPath, fields: [] }],
        });
        setTab(childKey);
    };

    const disconnectList = (childKey) => {
        onChange({ ...mapping, children: children.filter((child) => child.child !== childKey) });
        setTab(ROOT_TAB);
    };

    const sourceFor = (picked) => {
        if (tab === ROOT_TAB || !activeChild) {
            return picked.path;
        }

        return relativeToList(picked.path, activeChild.source);
    };

    const onPick = (picked) => {
        if (picked.isList) {
            const candidate = tab !== ROOT_TAB ? tab : target.children.find((child) => !children.some((mapped) => mapped.child === child.key))?.key;
            if (candidate) {
                connectList(candidate, picked.path);
            }

            return;
        }

        if (selected) {
            upsertField(selected, { source: sourceFor(picked), fixed: undefined });
            setSelected(null);
        }
    };

    const suggest = () => {
        const leaves = collectLeaves(scope ?? {});
        const next = [...currentMapping];

        currentFields.forEach((field) => {
            if (next.some((mapped) => mapped.target === field.name) || field.type === 'reference') {
                return;
            }

            const source = suggestSource(field.name, leaves);
            if (source) {
                next.push({ target: field.name, source, transforms: field.type === 'number' ? [{ fn: 'number', decimal: 'auto' }] : field.type === 'date' ? [{ fn: 'date', format: 'auto' }] : [] });
            }
        });

        setCurrentMapping(next);
    };

    const query = fieldQuery.trim().toLowerCase();
    const mappedNames = new Set(currentMapping.map((field) => field.target));
    const visibleFields = currentFields.filter((field) => {
        if (query) {
            return `${field.label} ${field.name} ${field.description ?? ''}`.toLowerCase().includes(query);
        }

        return showAll || field.required || field.essential || mappedNames.has(field.name) || tab !== ROOT_TAB;
    });
    const hiddenCount = currentFields.length - visibleFields.length;

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-3">
            <CoverageBar coverage={coverage} />

            <div className="grid min-h-0 flex-1 gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                <section className="flex min-h-[420px] flex-col rounded-2xl border border-gray-200 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-gray-900/40">
                    <header className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h3 className="text-sm font-semibold text-gray-900 dark:text-white">Recebido</h3>
                            <p className="text-xs text-gray-500 dark:text-gray-400">Arraste um campo até o destino</p>
                        </div>
                        <button
                            type="button"
                            onClick={onCapture}
                            className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium transition ${
                                listening
                                    ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200 dark:bg-rose-950/40 dark:text-rose-200 dark:ring-rose-900'
                                    : 'bg-white text-gray-700 ring-1 ring-gray-200 hover:text-indigo-700 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700'
                            }`}
                        >
                            {listening ? (
                                <>
                                    <span className="relative flex h-2 w-2">
                                        <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-rose-400 opacity-75" />
                                        <span className="relative inline-flex h-2 w-2 rounded-full bg-rose-500" />
                                    </span>
                                    Aguardando evento…
                                </>
                            ) : (
                                <>
                                    <Icon name="satellite-dish" />
                                    {samplePayload ? 'Capturar outro' : 'Capturar evento real'}
                                </>
                            )}
                        </button>
                    </header>
                    {samplePayload ? (
                        <JsonTreeView
                            payload={samplePayload}
                            mappedPaths={mappedPaths}
                            onPick={onPick}
                            pickHint={selected ? `Clique no campo recebido para ligar a "${currentFields.find((field) => field.name === selected)?.label ?? selected}"` : null}
                        />
                    ) : (
                        <EmptyState
                            icon="satellite-dish"
                            title="Sem amostra ainda"
                            text="Clique em Capturar evento real e dispare um evento no sistema de origem, ou cole um JSON na aba Testar. Você também pode digitar os caminhos à mão."
                        />
                    )}
                </section>

                <section className="flex min-h-[420px] flex-col rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-950">
                    <header className="flex flex-wrap items-center gap-2">
                        <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                            <Icon name={target.icon} />
                        </span>
                        <div className="min-w-0">
                            <h3 className="text-sm font-semibold text-gray-900 dark:text-white">{target.label}</h3>
                            <p className="text-xs text-gray-500 dark:text-gray-400">Campos do ERP</p>
                        </div>
                        <div className="ml-auto flex items-center gap-2">
                            {scope && (
                                <button type="button" onClick={suggest} className="inline-flex items-center gap-1.5 rounded-lg bg-violet-50 px-2.5 py-1.5 text-xs font-medium text-violet-700 hover:bg-violet-100 dark:bg-violet-950/40 dark:text-violet-200">
                                    <Icon name="wand-magic-sparkles" />
                                    Ligar por nome
                                </button>
                            )}
                        </div>
                    </header>

                    <nav className="mt-3 flex flex-wrap gap-1.5 border-b border-gray-100 pb-2 dark:border-gray-800">
                        <TabChip active={tab === ROOT_TAB} onClick={() => setTab(ROOT_TAB)} icon={target.icon} label="Principal" badge={`${coverage.root.mapped}/${coverage.root.required}`} />
                        {target.children.map((child) => {
                            const connected = children.some((mapped) => mapped.child === child.key);

                            return (
                                <TabChip
                                    key={child.key}
                                    active={tab === child.key}
                                    onClick={() => setTab(child.key)}
                                    icon={connected ? 'list-check' : 'list'}
                                    label={child.label}
                                    badge={connected ? 'ligada' : child.required ? 'obrigatória' : null}
                                    tone={connected ? 'emerald' : child.required ? 'amber' : 'gray'}
                                    onDropList={(path) => connectList(child.key, path)}
                                />
                            );
                        })}
                    </nav>

                    {tab !== ROOT_TAB && (
                        <ChildListHeader
                            childDef={activeChildDef}
                            mapped={activeChild}
                            lists={collectLists(samplePayload ?? {})}
                            onConnect={(path) => connectList(tab, path)}
                            onDisconnect={() => disconnectList(tab)}
                            errors={errors}
                            index={children.findIndex((child) => child.child === tab)}
                        />
                    )}

                    {(tab === ROOT_TAB || activeChild) && (
                        <>
                            <div className="relative mt-3">
                                <Icon name="magnifying-glass" className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400" />
                                <input
                                    type="search"
                                    value={fieldQuery}
                                    onChange={(event) => setFieldQuery(event.target.value)}
                                    placeholder={`Buscar entre ${currentFields.length} campos do ERP…`}
                                    className="w-full rounded-lg border border-gray-200 bg-white py-2 pl-8 pr-3 text-sm placeholder:text-gray-400 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100"
                                />
                            </div>

                            <ul className="mt-3 min-h-0 flex-1 space-y-2 overflow-y-auto pr-1">
                                {visibleFields.map((field) => {
                                    const mappedField = currentMapping.find((entry) => entry.target === field.name);
                                    const errorKey = errorKeyFor(tab, children, currentMapping, field.name);

                                    return (
                                        <FieldRow
                                            key={field.name}
                                            field={field}
                                            mapped={mappedField}
                                            scope={scope}
                                            root={samplePayload}
                                            defaults={tab === ROOT_TAB ? target.defaults : {}}
                                            selected={selected === field.name}
                                            expanded={expanded === `${tab}:${field.name}`}
                                            error={errorKey ? errors[`${errorPrefix}${errorKey}.target`] ?? errors[`${errorPrefix}${errorKey}.source`] ?? errors[`${errorPrefix}${errorKey}.transforms`] : null}
                                            actionRefs={actionRefs}
                                            onSelect={() => setSelected(selected === field.name ? null : field.name)}
                                            onToggleExpand={() => setExpanded(expanded === `${tab}:${field.name}` ? null : `${tab}:${field.name}`)}
                                            onDropPath={(picked) => upsertField(field.name, { source: sourceFor(picked), fixed: undefined })}
                                            onChange={(next) => upsertField(field.name, next)}
                                            onRemove={() => removeField(field.name)}
                                            catalog={catalog}
                                        />
                                    );
                                })}
                            </ul>

                            {!query && tab === ROOT_TAB && (hiddenCount > 0 || showAll) && (
                                <button
                                    type="button"
                                    onClick={() => setShowAll((current) => !current)}
                                    className="mt-2 inline-flex items-center gap-1.5 self-start text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                >
                                    <Icon name={showAll ? 'chevron-up' : 'chevron-down'} />
                                    {showAll ? 'Mostrar só os principais' : `Mais ${hiddenCount} campos opcionais`}
                                </button>
                            )}
                        </>
                    )}
                </section>
            </div>
        </div>
    );
}

function errorKeyFor(tab, children, currentMapping, name) {
    const fieldIndex = currentMapping.findIndex((entry) => entry.target === name);
    if (fieldIndex === -1) {
        return null;
    }

    if (tab === ROOT_TAB) {
        return `mapping.fields.${fieldIndex}`;
    }

    return `mapping.children.${children.findIndex((child) => child.child === tab)}.fields.${fieldIndex}`;
}

function firstElement(payload, listPath) {
    if (!payload || !listPath) {
        return null;
    }

    const value = getAtPath(payload, listPath);
    if (Array.isArray(value)) {
        return value.find((item) => item && typeof item === 'object') ?? null;
    }

    return value && typeof value === 'object' ? value : null;
}

export function computeCoverage(target, mapping) {
    if (!target) {
        return { root: { required: 0, mapped: 0 }, total: 0, done: 0, missing: [] };
    }

    const missing = [];
    const rootMapped = new Set((mapping?.fields ?? []).map((field) => field.target));
    const rootRequired = target.fields.filter((field) => field.required && !(field.name in (target.defaults ?? {})) && !(field.name === 'type' && target.group === 'Cadastros'));
    const rootDone = rootRequired.filter((field) => rootMapped.has(field.name));
    rootRequired.filter((field) => !rootMapped.has(field.name)).forEach((field) => missing.push(field.label));

    let total = rootRequired.length;
    let done = rootDone.length;

    target.children.forEach((child) => {
        const mappedChild = (mapping?.children ?? []).find((entry) => entry.child === child.key);
        if (child.required) {
            total += 1;
            if (mappedChild) {
                done += 1;
            } else {
                missing.push(child.label);
            }
        }

        if (!mappedChild) {
            return;
        }

        const childMapped = new Set((mappedChild.fields ?? []).map((field) => field.target));
        child.fields.filter((field) => field.required).forEach((field) => {
            total += 1;
            if (childMapped.has(field.name)) {
                done += 1;
            } else {
                missing.push(`${child.label} › ${field.label}`);
            }
        });
    });

    return { root: { required: rootRequired.length, mapped: rootDone.length }, total, done, missing };
}

function CoverageBar({ coverage }) {
    const percent = coverage.total === 0 ? 100 : Math.round((coverage.done / coverage.total) * 100);
    const complete = percent === 100;

    return (
        <div className={`flex flex-wrap items-center gap-3 rounded-xl border px-4 py-2.5 ${complete ? 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30' : 'border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30'}`}>
            <Icon name={complete ? 'circle-check' : 'circle-exclamation'} className={complete ? 'text-emerald-600' : 'text-amber-600'} />
            <p className="text-sm font-medium text-gray-800 dark:text-gray-100">
                {complete ? 'Todos os obrigatórios têm origem' : `${coverage.done} de ${coverage.total} obrigatórios ligados`}
            </p>
            <div className="h-1.5 w-40 overflow-hidden rounded-full bg-white/80 dark:bg-gray-800">
                <div className={`h-full rounded-full transition-all ${complete ? 'bg-emerald-500' : 'bg-amber-500'}`} style={{ width: `${percent}%` }} />
            </div>
            {!complete && (
                <p className="truncate text-xs text-amber-800 dark:text-amber-200">Faltam: {coverage.missing.slice(0, 4).join(', ')}{coverage.missing.length > 4 ? '…' : ''}</p>
            )}
        </div>
    );
}

function TabChip({ active, onClick, icon, label, badge, tone = 'gray', onDropList }) {
    const [over, setOver] = useState(false);
    const tones = {
        gray: 'bg-gray-100 text-gray-500 dark:bg-gray-800',
        emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-200',
        amber: 'bg-amber-100 text-amber-700 dark:bg-amber-900/60 dark:text-amber-200',
    };

    return (
        <button
            type="button"
            onClick={onClick}
            onDragOver={onDropList ? (event) => { event.preventDefault(); setOver(true); } : undefined}
            onDragLeave={onDropList ? () => setOver(false) : undefined}
            onDrop={onDropList ? (event) => {
                event.preventDefault();
                setOver(false);
                const picked = readDrop(event);
                if (picked?.isList) {
                    onDropList(picked.path);
                }
            } : undefined}
            className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium transition ${
                active ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800'
            } ${over ? 'ring-2 ring-fuchsia-400' : ''}`}
        >
            <Icon name={icon} />
            {label}
            {badge && <span className={`rounded px-1 text-[10px] ${active ? 'bg-white/20 text-white' : tones[tone]}`}>{badge}</span>}
        </button>
    );
}

function ChildListHeader({ childDef, mapped, lists, onConnect, onDisconnect, errors, index }) {
    const [over, setOver] = useState(false);
    const sourceError = index >= 0 ? errors[`mapping.children.${index}.source`] : null;

    return (
        <div
            onDragOver={(event) => { event.preventDefault(); setOver(true); }}
            onDragLeave={() => setOver(false)}
            onDrop={(event) => {
                event.preventDefault();
                setOver(false);
                const picked = readDrop(event);
                if (picked?.isList) {
                    onConnect(picked.path);
                }
            }}
            className={`mt-3 rounded-xl border-2 border-dashed p-3 transition ${
                over ? 'border-fuchsia-400 bg-fuchsia-50/70 dark:bg-fuchsia-950/30' : mapped ? 'border-emerald-200 bg-emerald-50/50 dark:border-emerald-900 dark:bg-emerald-950/20' : 'border-gray-200 dark:border-gray-700'
            }`}
        >
            {mapped ? (
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <Icon name="list-check" className="text-emerald-600" />
                    <span className="text-gray-700 dark:text-gray-200">Uma linha de <strong>{childDef?.label}</strong> para cada item de</span>
                    <code className="rounded bg-white px-1.5 py-0.5 text-xs text-fuchsia-700 ring-1 ring-fuchsia-200 dark:bg-gray-900 dark:text-fuchsia-300 dark:ring-fuchsia-900">{mapped.source}</code>
                    <button type="button" onClick={onDisconnect} className="ml-auto text-xs text-gray-500 hover:text-rose-600">Desligar lista</button>
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                    <Icon name="arrow-left-long" className="text-fuchsia-500" />
                    <span>Arraste uma <strong>lista</strong> do payload para gerar <strong>{childDef?.label}</strong>{childDef?.required ? ' (obrigatório)' : ''}</span>
                    {lists.length > 0 && (
                        <select
                            onChange={(event) => event.target.value && onConnect(event.target.value)}
                            defaultValue=""
                            className="ml-auto rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-900"
                        >
                            <option value="">ou escolha…</option>
                            {lists.map((list) => <option key={list.path} value={list.path}>{list.path} ({list.count})</option>)}
                        </select>
                    )}
                </div>
            )}
            {sourceError && <p className="mt-1 text-xs text-rose-600">{sourceError}</p>}
        </div>
    );
}

function readDrop(event) {
    try {
        return JSON.parse(event.dataTransfer.getData(INBOUND_DRAG_TYPE));
    } catch {
        return null;
    }
}

function FieldRow({ field, mapped, scope, root, defaults, selected, expanded, error, onSelect, onToggleExpand, onDropPath, onChange, onRemove, catalog, actionRefs = [] }) {
    const [over, setOver] = useState(false);
    const preview = mapped ? previewField(mapped, scope, root) : null;
    const hasFixed = mapped?.fixed !== undefined && mapped?.fixed !== '';
    const transformCount = mapped?.transforms?.length ?? 0;
    const defaultValue = defaults?.[field.name];

    return (
        <li
            onDragOver={(event) => { event.preventDefault(); setOver(true); }}
            onDragLeave={() => setOver(false)}
            onDrop={(event) => {
                event.preventDefault();
                setOver(false);
                const picked = readDrop(event);
                if (picked && !picked.isList) {
                    onDropPath(picked);
                }
            }}
            className={`rounded-xl border transition ${
                over
                    ? 'border-indigo-400 bg-indigo-50 shadow-sm dark:bg-indigo-950/40'
                    : selected
                        ? 'border-indigo-300 ring-2 ring-indigo-500/20'
                        : error || preview?.error
                            ? 'border-rose-200 dark:border-rose-900'
                            : mapped
                                ? 'border-emerald-200 dark:border-emerald-900/70'
                                : field.required
                                    ? 'border-amber-200 dark:border-amber-900/70'
                                    : 'border-gray-200 dark:border-gray-800'
            }`}
        >
            <div className="flex items-center gap-3 px-3 py-2">
                <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5">
                        <span className="truncate text-sm font-medium text-gray-900 dark:text-gray-100">{field.label}</span>
                        {field.required && <span className="text-indigo-500" title="Obrigatório">*</span>}
                        <span className="rounded bg-gray-100 px-1 text-[10px] text-gray-500 dark:bg-gray-800 dark:text-gray-400">{FIELD_TYPE_LABELS[field.type] ?? field.type}</span>
                    </div>
                    <p className="truncate font-mono text-[11px] text-gray-400" title={field.description ?? ''}>
                        {field.name}
                        {field.description && field.description !== field.label ? ` · ${field.description}` : ''}
                    </p>
                </div>

                <div className="flex min-w-0 max-w-[55%] items-center gap-1.5">
                    {mapped ? (
                        <>
                            <span className={`truncate rounded-md px-2 py-1 font-mono text-xs ${hasFixed ? 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200' : 'bg-indigo-50 text-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-200'}`} title={hasFixed ? 'Valor fixo' : mapped.source}>
                                {hasFixed ? `= ${mapped.fixed}` : isActionReference(mapped.source) ? `↳ ${actionRefs.find((ref) => mapped.source.startsWith(`$actions.${ref.key}.`))?.name ?? mapped.source}` : mapped.source ?? 'modelo'}
                            </span>
                            {preview && scope && (
                                <span className={`hidden truncate text-xs xl:inline ${preview.error ? 'text-rose-600' : 'text-gray-500 dark:text-gray-400'}`} title={preview.error ?? previewValue(preview.value)}>
                                    → {preview.error ?? preview.pending ?? previewValue(preview.value)}
                                </span>
                            )}
                        </>
                    ) : field.type === 'reference' && actionRefs.length > 0 && !selected ? (
                        <ActionRefPicker refs={actionRefs} onPick={(key) => onChange({ source: actionReference(key), fixed: undefined, transforms: [] })} onManual={onSelect} />
                    ) : (
                        <button type="button" onClick={onSelect} className={`rounded-md border border-dashed px-2 py-1 text-xs transition ${selected ? 'border-indigo-400 text-indigo-700' : 'border-gray-300 text-gray-400 hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-600'}`}>
                            {selected ? 'Clique no recebido…' : defaultValue !== undefined ? `padrão: ${defaultValue}` : 'Arraste aqui'}
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={onToggleExpand}
                        className={`relative rounded-md p-1.5 text-xs transition ${expanded ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900' : 'text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800'}`}
                        title="Transformações e valor fixo"
                    >
                        <Icon name="sliders" />
                        {transformCount > 0 && (
                            <span className="absolute -right-1 -top-1 flex h-3.5 w-3.5 items-center justify-center rounded-full bg-violet-600 text-[9px] font-bold text-white">{transformCount}</span>
                        )}
                    </button>
                    {mapped && (
                        <button type="button" onClick={onRemove} className="rounded-md p-1.5 text-xs text-gray-400 hover:bg-rose-50 hover:text-rose-600" title="Desligar">
                            <Icon name="link-slash" />
                        </button>
                    )}
                </div>
            </div>
            {(error || preview?.error) && <p className="px-3 pb-2 text-xs text-rose-600">{error ?? preview.error}</p>}
            {field.options?.length > 0 && expanded && (
                <p className="px-3 pb-1 text-[11px] text-gray-500">Valores aceitos: {field.options.map((option) => option.value).join(', ')}</p>
            )}
            {expanded && (
                <div className="border-t border-gray-100 bg-gray-50/60 p-3 dark:border-gray-800 dark:bg-gray-900/40">
                    <TransformPipelineEditor
                        field={mapped ?? { target: field.name, transforms: [] }}
                        onChange={(next) => onChange({ source: next.source, fixed: next.fixed, transforms: next.transforms })}
                        transforms={catalog?.transforms ?? []}
                        lookupTables={catalog?.lookupTables ?? []}
                        targets={catalog?.targets ?? []}
                    />
                    {field.type === 'reference' && !mapped?.transforms?.some((step) => ['lookup', 'link_lookup'].includes(step.fn)) && (
                        <p className="mt-2 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-800 dark:bg-sky-950/40 dark:text-sky-200">
                            <Icon name="lightbulb" className="mr-1" />
                            Este campo espera o ID interno de {field.reference?.table}. Use <strong>Buscar no ERP</strong> (ex.: CPF/CNPJ, SKU) ou <strong>ID externo já recebido</strong>.
                        </p>
                    )}
                </div>
            )}
        </li>
    );
}

/**
 * Campo de referência (ex.: cliente da venda) pode usar o registro gravado por uma ação anterior do mesmo evento.
 */
function ActionRefPicker({ refs, onPick, onManual }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="relative">
            <button
                type="button"
                onClick={() => setOpen((current) => !current)}
                className="inline-flex items-center gap-1 rounded-md border border-dashed border-violet-300 px-2 py-1 text-xs text-violet-700 hover:bg-violet-50 dark:border-violet-800 dark:text-violet-200 dark:hover:bg-violet-950/40"
            >
                <Icon name="link" />
                Usar registro de…
            </button>
            {open && (
                <div className="absolute right-0 z-20 mt-1 w-64 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900">
                    <p className="border-b border-gray-100 px-3 py-2 text-[11px] text-gray-500 dark:border-gray-800">Registro gravado por uma ação anterior deste evento</p>
                    {refs.map((ref) => (
                        <button
                            key={ref.key}
                            type="button"
                            onClick={() => { onPick(ref.key); setOpen(false); }}
                            className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-violet-50 dark:hover:bg-violet-950/40"
                        >
                            <Icon name={ref.icon ?? 'cube'} className="text-violet-500" />
                            <span className="min-w-0 flex-1 truncate">{ref.name}</span>
                            <span className="truncate text-[11px] text-gray-400">{ref.targetLabel}</span>
                        </button>
                    ))}
                    <button type="button" onClick={() => { onManual(); setOpen(false); }} className="w-full border-t border-gray-100 px-3 py-2 text-left text-xs text-gray-500 hover:text-indigo-600 dark:border-gray-800">
                        Ligar a um campo recebido
                    </button>
                </div>
            )}
        </div>
    );
}

function EmptyState({ icon, title, text }) {
    return (
        <div className="flex flex-1 flex-col items-center justify-center px-6 py-10 text-center">
            <Icon name={icon} className="text-3xl text-indigo-300 dark:text-indigo-700" />
            <p className="mt-3 text-sm font-semibold text-gray-800 dark:text-gray-100">{title}</p>
            <p className="mt-1 max-w-sm text-xs leading-relaxed text-gray-500 dark:text-gray-400">{text}</p>
        </div>
    );
}
