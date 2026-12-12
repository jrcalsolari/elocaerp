import Icon from '@/Components/Icon';
import { inputClasses, selectClasses } from '@/config/formClasses';
import { useMemo, useState } from 'react';

/**
 * Pipeline de transformações de um campo: valor fixo (opcional) + passos em ordem, cada um com seus parâmetros.
 */
export default function TransformPipelineEditor({ field, onChange, transforms, lookupTables = [], targets = [] }) {
    const [adding, setAdding] = useState(false);
    const steps = field.transforms ?? [];
    const catalog = useMemo(() => Object.fromEntries(transforms.map((transform) => [transform.fn, transform])), [transforms]);
    const groups = useMemo(() => {
        const grouped = {};
        transforms.forEach((transform) => {
            grouped[transform.group] = [...(grouped[transform.group] ?? []), transform];
        });

        return Object.entries(grouped);
    }, [transforms]);

    const update = (patch) => onChange({ ...field, ...patch });
    const updateStep = (index, patch) => update({ transforms: steps.map((step, i) => (i === index ? { ...step, ...patch } : step)) });
    const removeStep = (index) => update({ transforms: steps.filter((_, i) => i !== index) });
    const moveStep = (index, direction) => {
        const next = [...steps];
        const target = index + direction;
        if (target < 0 || target >= next.length) {
            return;
        }
        [next[index], next[target]] = [next[target], next[index]];
        update({ transforms: next });
    };
    const addStep = (fn) => {
        const defaults = fn === 'value_map' ? { map: [{ from: '', to: '' }], fallback: 'keep' } : fn === 'number' ? { decimal: 'auto' } : fn === 'date' ? { format: 'auto' } : {};
        update({ transforms: [...steps, { fn, ...defaults }] });
        setAdding(false);
    };

    return (
        <div className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="block">
                    <span className="text-xs font-medium text-gray-600 dark:text-gray-300">Valor fixo (ignora o payload)</span>
                    <input
                        type="text"
                        value={field.fixed ?? ''}
                        onChange={(event) => update({ fixed: event.target.value === '' ? undefined : event.target.value })}
                        placeholder="Deixe vazio para usar o campo recebido"
                        className={`${inputClasses} mt-1 !py-1.5`}
                    />
                </label>
                <label className="block">
                    <span className="text-xs font-medium text-gray-600 dark:text-gray-300">Caminho no payload</span>
                    <input
                        type="text"
                        value={field.source ?? ''}
                        onChange={(event) => update({ source: event.target.value || undefined })}
                        placeholder="$.cliente.nome"
                        className={`${inputClasses} mt-1 !py-1.5 font-mono`}
                    />
                </label>
            </div>

            <div>
                <p className="text-xs font-medium text-gray-600 dark:text-gray-300">Transformações, em ordem</p>
                {steps.length === 0 && (
                    <p className="mt-1 text-xs text-gray-400">Nenhuma: o valor recebido é usado como está.</p>
                )}
                <ol className="mt-2 space-y-2">
                    {steps.map((step, index) => {
                        const definition = catalog[step.fn];

                        return (
                            <li key={index} className="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                                <div className="flex items-center gap-2">
                                    <span className="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-bold text-indigo-700 dark:bg-indigo-900 dark:text-indigo-200">
                                        {index + 1}
                                    </span>
                                    <span className="text-sm font-medium text-gray-800 dark:text-gray-100">{definition?.label ?? step.fn}</span>
                                    <span className="truncate text-xs text-gray-400">{definition?.hint}</span>
                                    <div className="ml-auto flex items-center gap-0.5">
                                        <IconButton icon="arrow-up" label="Subir" disabled={index === 0} onClick={() => moveStep(index, -1)} />
                                        <IconButton icon="arrow-down" label="Descer" disabled={index === steps.length - 1} onClick={() => moveStep(index, 1)} />
                                        <IconButton icon="trash-can" label="Remover" onClick={() => removeStep(index)} danger />
                                    </div>
                                </div>
                                {(definition?.params ?? []).length > 0 && (
                                    <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                        {definition.params.map((param) => (
                                            <StepParam
                                                key={param.name}
                                                param={param}
                                                step={step}
                                                onChange={(value) => updateStep(index, { [param.name]: value, ...(param.name === 'table' ? { column: '' } : {}) })}
                                                lookupTables={lookupTables}
                                                targets={targets}
                                            />
                                        ))}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ol>

                {adding ? (
                    <div className="mt-2 rounded-xl border border-indigo-200 bg-indigo-50/50 p-3 dark:border-indigo-900 dark:bg-indigo-950/30">
                        <div className="flex items-center justify-between">
                            <p className="text-xs font-semibold text-indigo-800 dark:text-indigo-200">Escolha a transformação</p>
                            <button type="button" onClick={() => setAdding(false)} className="text-xs text-gray-500 hover:text-gray-800">Cancelar</button>
                        </div>
                        <div className="mt-2 grid gap-3 sm:grid-cols-2">
                            {groups.map(([group, items]) => (
                                <div key={group}>
                                    <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">{group}</p>
                                    <div className="mt-1 flex flex-wrap gap-1.5">
                                        {items.map((transform) => (
                                            <button
                                                key={transform.fn}
                                                type="button"
                                                onClick={() => addStep(transform.fn)}
                                                title={transform.hint}
                                                className="rounded-full border border-gray-200 bg-white px-2.5 py-1 text-xs text-gray-700 transition hover:border-indigo-300 hover:text-indigo-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200"
                                            >
                                                {transform.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                ) : (
                    <button
                        type="button"
                        onClick={() => setAdding(true)}
                        className="mt-2 inline-flex items-center gap-1.5 rounded-lg border border-dashed border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-600 hover:border-indigo-300 hover:text-indigo-700 dark:border-gray-600 dark:text-gray-300"
                    >
                        <Icon name="wand-magic-sparkles" />
                        Adicionar transformação
                    </button>
                )}
            </div>
        </div>
    );
}

function IconButton({ icon, label, onClick, disabled = false, danger = false }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            aria-label={label}
            title={label}
            className={`rounded-md p-1 text-xs transition disabled:opacity-30 ${
                danger ? 'text-gray-400 hover:bg-rose-50 hover:text-rose-600' : 'text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800'
            }`}
        >
            <Icon name={icon} />
        </button>
    );
}

function StepParam({ param, step, onChange, lookupTables, targets }) {
    const value = step[param.name];
    const label = <span className="text-[11px] font-medium text-gray-500 dark:text-gray-400">{param.label}</span>;
    const compact = '!py-1.5 text-xs';

    if (param.type === 'select') {
        return (
            <label className="block">
                {label}
                <select value={value ?? param.options?.[0]?.value ?? ''} onChange={(event) => onChange(event.target.value)} className={`${selectClasses} ${compact} mt-0.5`}>
                    {param.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                </select>
            </label>
        );
    }

    if (param.type === 'table') {
        return (
            <label className="block">
                {label}
                <select value={value ?? ''} onChange={(event) => onChange(event.target.value)} className={`${selectClasses} ${compact} mt-0.5`}>
                    <option value="">Selecione…</option>
                    {lookupTables.map((table) => <option key={table.table} value={table.table}>{table.label}</option>)}
                </select>
            </label>
        );
    }

    if (param.type === 'column') {
        const columns = lookupTables.find((table) => table.table === step.table)?.columns ?? [];

        return (
            <label className="block">
                {label}
                <select value={value ?? ''} onChange={(event) => onChange(event.target.value)} disabled={!step.table} className={`${selectClasses} ${compact} mt-0.5`}>
                    <option value="">{step.table ? 'Selecione…' : 'Escolha a tabela'}</option>
                    {columns.map((column) => <option key={column.name} value={column.name}>{column.label}</option>)}
                </select>
            </label>
        );
    }

    if (param.type === 'target') {
        return (
            <label className="block">
                {label}
                <select value={value ?? ''} onChange={(event) => onChange(event.target.value)} className={`${selectClasses} ${compact} mt-0.5`}>
                    <option value="">Selecione…</option>
                    {targets.map((target) => <option key={target.key} value={target.key}>{target.label}</option>)}
                </select>
            </label>
        );
    }

    if (param.type === 'boolean') {
        return (
            <label className="flex items-center gap-2 pt-4 text-xs text-gray-700 dark:text-gray-200">
                <input type="checkbox" checked={Boolean(value)} onChange={(event) => onChange(event.target.checked)} className="rounded border-gray-300 text-indigo-600" />
                {param.label}
            </label>
        );
    }

    if (param.type === 'map') {
        const rows = Array.isArray(value) ? value : [];
        const setRows = (next) => onChange(next);

        return (
            <div className="sm:col-span-2">
                {label}
                <div className="mt-1 space-y-1.5">
                    {rows.map((row, index) => (
                        <div key={index} className="flex items-center gap-2">
                            <input
                                type="text"
                                value={row.from ?? ''}
                                onChange={(event) => setRows(rows.map((r, i) => (i === index ? { ...r, from: event.target.value } : r)))}
                                placeholder="Recebido (ex.: paid)"
                                className={`${inputClasses} ${compact} font-mono`}
                            />
                            <Icon name="arrow-right-long" className="shrink-0 text-gray-400" />
                            <input
                                type="text"
                                value={row.to ?? ''}
                                onChange={(event) => setRows(rows.map((r, i) => (i === index ? { ...r, to: event.target.value } : r)))}
                                placeholder="No ERP (ex.: approved)"
                                className={`${inputClasses} ${compact} font-mono`}
                            />
                            <IconButton icon="xmark" label="Remover linha" onClick={() => setRows(rows.filter((_, i) => i !== index))} danger />
                        </div>
                    ))}
                    <button type="button" onClick={() => setRows([...rows, { from: '', to: '' }])} className="text-xs font-medium text-indigo-600 hover:text-indigo-500">
                        + linha
                    </button>
                </div>
            </div>
        );
    }

    return (
        <label className={`block ${param.name === 'template' ? 'sm:col-span-2' : ''}`}>
            {label}
            <input
                type={param.type === 'number' ? 'number' : 'text'}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value)}
                placeholder={param.placeholder ?? ''}
                className={`${inputClasses} ${compact} mt-0.5 ${param.name === 'template' ? 'font-mono' : ''}`}
            />
        </label>
    );
}
