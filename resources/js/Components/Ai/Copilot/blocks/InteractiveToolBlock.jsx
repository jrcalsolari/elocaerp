import Chart from '@/Components/Chart';
import RangeSlider from '@/Components/Form/RangeSlider';
import Icon from '@/Components/Icon';
import { safeEvaluate } from '@/utils/safeExpression';
import { shareAiTool, saveAiTool } from '@/utils/aiApi';
import { useMemo, useState } from 'react';
import { useCopilotActions } from './CopilotActionsContext';
import { formatBlockValue } from './format';

function initialValues(inputs) {
    return Object.fromEntries((inputs ?? []).map((input) => [input.key, input.type === 'date' ? input.default : Number(input.default)]));
}

/** Avalia os resultados em ordem: cada um pode usar entradas, dados da empresa e resultados anteriores. */
function evaluateOutputs(outputs, variables) {
    const scope = { ...variables };
    const values = {};

    (outputs ?? []).forEach((output) => {
        const value = safeEvaluate(output.formula, scope);
        values[output.key] = value;
        scope[output.key] = value;
    });

    return values;
}

function numericVariables(inputs, values) {
    return Object.fromEntries((inputs ?? []).filter((input) => input.type !== 'date').map((input) => [input.key, Number(values[input.key])]));
}

function InputControl({ input, value, onChange }) {
    if (input.type === 'select') {
        return (
            <label className="block text-xs">
                <span className="mb-1 block font-medium text-gray-700 dark:text-gray-200">{input.label}</span>
                <select
                    value={value}
                    onChange={(event) => onChange(Number(event.target.value))}
                    className="w-full rounded-lg border-gray-300 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800"
                >
                    {input.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                </select>
            </label>
        );
    }

    if (input.type === 'date') {
        return (
            <label className="block text-xs">
                <span className="mb-1 block font-medium text-gray-700 dark:text-gray-200">{input.label}</span>
                <input
                    type="date"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    className="w-full rounded-lg border-gray-300 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800"
                />
            </label>
        );
    }

    if (input.type === 'slider') {
        return (
            <RangeSlider
                label={input.label}
                min={input.min}
                max={input.max}
                step={input.step}
                value={value}
                valueLabel={formatBlockValue(value, input.format)}
                onChange={onChange}
            />
        );
    }

    return (
        <label className="block text-xs">
            <span className="mb-1 block font-medium text-gray-700 dark:text-gray-200">{input.label}</span>
            <div className="relative">
                {input.format === 'currency' && <span className="pointer-events-none absolute inset-y-0 left-2.5 flex items-center text-gray-400">R$</span>}
                <input
                    type="number"
                    inputMode="decimal"
                    min={input.min}
                    max={input.max}
                    step={input.step}
                    value={Number.isFinite(value) ? value : ''}
                    onChange={(event) => onChange(event.target.value === '' ? input.min : Math.min(input.max, Math.max(input.min, Number(event.target.value))))}
                    className={`w-full rounded-lg border-gray-300 py-1.5 text-right text-sm tabular-nums dark:border-gray-700 dark:bg-gray-800 ${input.format === 'currency' ? 'pl-9' : ''}`}
                />
                {input.format === 'percent' && <span className="pointer-events-none absolute inset-y-0 right-7 flex items-center text-gray-400">%</span>}
            </div>
        </label>
    );
}

function KpisSection({ section, outputsByKey, values }) {
    return (
        <div className="grid grid-cols-2 gap-2">
            {section.outputs.map((key) => {
                const output = outputsByKey[key];

                return output ? (
                    <div key={key} className="rounded-lg border border-gray-200 bg-gray-50/60 px-2.5 py-2 dark:border-gray-700 dark:bg-gray-800/60">
                        <p className="truncate text-[11px] text-gray-500 dark:text-gray-400">{output.label}</p>
                        <p className="text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">{formatBlockValue(values[key], output.format)}</p>
                    </div>
                ) : null;
            })}
        </div>
    );
}

function ScenariosSection({ section, block, values: currentValues, baseline }) {
    const input = block.inputs.find((item) => item.key === section.input);
    const outputsByKey = Object.fromEntries(block.outputs.map((output) => [output.key, output]));
    const rows = section.values.map((value) => {
        const variables = { ...baseline, ...numericVariables(block.inputs, currentValues), [section.input]: value };

        return { value, results: evaluateOutputs(block.outputs, variables) };
    });
    const chartOutputs = section.outputs.filter((key) => outputsByKey[key]?.format === outputsByKey[section.outputs[0]]?.format);

    return (
        <div className="space-y-2">
            <div className="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table className="min-w-full text-xs">
                    <thead className="bg-gray-50 text-gray-500 dark:bg-gray-800">
                        <tr>
                            <th className="px-2.5 py-1.5 text-left font-semibold">{input?.label}</th>
                            {section.outputs.map((key) => <th key={key} className="px-2.5 py-1.5 text-right font-semibold">{outputsByKey[key]?.label}</th>)}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {rows.map((row) => (
                            <tr key={row.value}>
                                <td className="px-2.5 py-1.5 tabular-nums text-gray-700 dark:text-gray-200">{formatBlockValue(row.value, input?.format)}</td>
                                {section.outputs.map((key) => (
                                    <td key={key} className="px-2.5 py-1.5 text-right tabular-nums text-gray-900 dark:text-gray-100">
                                        {formatBlockValue(row.results[key], outputsByKey[key]?.format)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {section.chart && chartOutputs.length > 0 && (
                <Chart
                    chartType="column"
                    categories={rows.map((row) => formatBlockValue(row.value, input?.format))}
                    series={chartOutputs.map((key) => ({ label: outputsByKey[key].label, data: rows.map((row) => row.results[key] ?? 0) }))}
                    format={outputsByKey[chartOutputs[0]]?.format === 'currency' ? 'currency' : 'number'}
                    height={220}
                />
            )}
        </div>
    );
}

function DatasetTable({ dataset }) {
    if (! dataset || dataset.rows.length === 0) {
        return <p className="text-xs text-gray-500">Nenhum dado encontrado para esta consulta.</p>;
    }

    return (
        <div className="max-h-64 overflow-auto rounded-lg border border-gray-200 dark:border-gray-700">
            <table className="min-w-full text-xs">
                <thead className="sticky top-0 bg-gray-50 text-gray-500 dark:bg-gray-800">
                    <tr>{dataset.columns.map((column) => <th key={column} className="px-2.5 py-1.5 text-left font-semibold">{column}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                    {dataset.rows.map((row, index) => (
                        <tr key={index}>
                            {dataset.columns.map((column) => (
                                <td key={column} className="px-2.5 py-1.5 tabular-nums text-gray-700 dark:text-gray-200">
                                    {typeof row[column] === 'number' ? formatBlockValue(row[column]) : String(row[column] ?? '—')}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
            {dataset.truncated && <p className="px-2.5 py-1 text-[10px] text-gray-400">Mostrando as primeiras linhas.</p>}
        </div>
    );
}

function DatasetChart({ section, dataset }) {
    if (! dataset || dataset.rows.length === 0) {
        return <p className="text-xs text-gray-500">Nenhum dado encontrado para esta consulta.</p>;
    }

    const labelColumn = section.label_column && dataset.columns.includes(section.label_column)
        ? section.label_column
        : dataset.columns.find((column) => ! section.value_columns.includes(column)) ?? dataset.columns[0];

    return (
        <Chart
            chartType={section.chart_type}
            categories={dataset.rows.map((row) => String(row[labelColumn] ?? '—'))}
            series={section.value_columns.map((column) => ({ label: column, data: dataset.rows.map((row) => Number(row[column] ?? 0)) }))}
            format={section.format === 'currency' ? 'currency' : 'number'}
            height={220}
        />
    );
}

function SaveBar({ block, source }) {
    const actions = useCopilotActions();
    const [saved, setSaved] = useState(block.saved_tool ?? null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const canSave = ! saved && actions?.canSaveTools && actions?.conversationId && source?.messageId && ! String(source.messageId).startsWith('local-');

    const run = async (action) => {
        setBusy(true);
        setError(null);

        try {
            const tool = await action();
            setSaved(tool);
            actions?.onToolsChanged?.();
        } catch (err) {
            setError(err?.response?.data?.message || 'Não foi possível concluir. Tente de novo.');
        } finally {
            setBusy(false);
        }
    };

    if (! canSave && ! saved) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-2 border-t border-gray-100 pt-2 dark:border-gray-800">
            {canSave && (
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => run(() => saveAiTool({ conversationId: actions.conversationId, messageId: source.messageId, blockIndex: source.index }))}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-500 disabled:opacity-60"
                >
                    <Icon name="bookmark" className="text-[10px]" />
                    Salvar ferramenta
                </button>
            )}
            {saved && (
                <span className="inline-flex items-center gap-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                    <Icon name="circle-check" className="text-[10px]" />
                    {saved.is_owner ? 'Salva em Minhas ferramentas' : `Compartilhada por ${saved.owner_name ?? 'um colega'}`}
                </span>
            )}
            {saved?.is_owner && actions?.canShareTools && (
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => run(() => shareAiTool(saved.id, saved.visibility === 'company' ? 'private' : 'company'))}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 disabled:opacity-60 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    <Icon name={saved.visibility === 'company' ? 'lock' : 'users'} className="text-[10px]" />
                    {saved.visibility === 'company' ? 'Deixar só para mim' : 'Compartilhar com a empresa'}
                </button>
            )}
            {error && <span className="text-xs text-red-600">{error}</span>}
        </div>
    );
}

/**
 * Ferramenta criada pelo copiloto: entradas e fórmulas validadas pelo servidor, recalculadas ao vivo no navegador.
 * Dados da empresa chegam já agregados (com as permissões de quem abre); nenhum código gerado é executado.
 */
export default function InteractiveToolBlock({ block, source }) {
    const [values, setValues] = useState(() => initialValues(block.inputs));
    const baseline = block.baseline ?? {};
    const results = useMemo(
        () => evaluateOutputs(block.outputs, { ...baseline, ...numericVariables(block.inputs, values) }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [block.outputs, block.inputs, block.baseline, values],
    );
    const outputsByKey = useMemo(() => Object.fromEntries((block.outputs ?? []).map((output) => [output.key, output])), [block.outputs]);

    return (
        <section className="overflow-hidden rounded-xl border border-violet-200 bg-white dark:border-violet-900 dark:bg-gray-900">
            <header className="flex items-center justify-between gap-2 border-b border-violet-100 bg-violet-50/60 px-3 py-2 dark:border-violet-900 dark:bg-violet-950/40">
                <div className="min-w-0">
                    <p className="flex items-center gap-1.5 text-sm font-semibold text-violet-950 dark:text-violet-100">
                        <Icon name="screwdriver-wrench" className="text-xs" />
                        <span className="truncate">{block.title}</span>
                    </p>
                    {block.description && <p className="mt-0.5 text-[11px] text-violet-800/80 dark:text-violet-200/80">{block.description}</p>}
                </div>
                <button
                    type="button"
                    onClick={() => setValues(initialValues(block.inputs))}
                    className="shrink-0 text-[11px] font-medium text-violet-600 hover:text-violet-800 dark:text-violet-300"
                >
                    Restaurar
                </button>
            </header>

            <div className="space-y-3 p-3">
                {block.unavailable?.length > 0 && (
                    <div className="rounded-lg bg-amber-50 px-2.5 py-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                        <p className="font-semibold">Alguns dados não puderam ser carregados</p>
                        <ul className="list-inside list-disc">{block.unavailable.map((item) => <li key={item}>{item}</li>)}</ul>
                    </div>
                )}

                {(block.inputs ?? []).length > 0 && (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {block.inputs.map((input) => (
                            <div key={input.key} className={input.type === 'slider' ? 'sm:col-span-2' : ''}>
                                <InputControl
                                    input={input}
                                    value={values[input.key]}
                                    onChange={(value) => setValues((current) => ({ ...current, [input.key]: value }))}
                                />
                                {input.default_from && (
                                    <p className="mt-0.5 flex items-start gap-1 text-[10px] text-violet-600 dark:text-violet-300">
                                        <Icon name="database" className="mt-0.5 text-[9px]" />
                                        <span>Começa no valor real: {block.origins?.[input.default_from] ?? 'dado da empresa'}</span>
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                )}

                {(block.sections ?? []).map((section, index) => (
                    <div key={`${section.type}-${index}`} className="space-y-1.5">
                        {section.title && <p className="text-xs font-semibold text-gray-700 dark:text-gray-200">{section.title}</p>}
                        {section.type === 'kpis' && <KpisSection section={section} outputsByKey={outputsByKey} values={results} />}
                        {section.type === 'scenarios' && <ScenariosSection section={section} block={block} values={values} baseline={baseline} />}
                        {section.type === 'table' && <DatasetTable dataset={block.data?.[section.dataset]} />}
                        {section.type === 'chart' && <DatasetChart section={section} dataset={block.data?.[section.dataset]} />}
                        {section.type === 'cards' && (
                            <div className="grid gap-2 sm:grid-cols-2">
                                {section.items.map((card, cardIndex) => (
                                    <div key={cardIndex} className="rounded-lg bg-violet-50/60 px-2.5 py-2 text-xs dark:bg-violet-950/30">
                                        {card.title && <p className="font-semibold text-violet-950 dark:text-violet-100">{card.title}</p>}
                                        <p className="text-gray-700 dark:text-gray-300">{card.text}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                ))}

                {(block.premises?.length > 0 || Object.keys(block.origins ?? {}).length > 0) && (
                    <details className="text-xs text-gray-600 dark:text-gray-300">
                        <summary className="cursor-pointer font-medium text-gray-500">Premissas e origem dos números</summary>
                        {block.premises?.length > 0 && (
                            <ul className="mt-1 list-inside list-disc space-y-0.5">{block.premises.map((item) => <li key={item}>{item}</li>)}</ul>
                        )}
                        {Object.keys(block.origins ?? {}).length > 0 && (
                            <div className="mt-2 rounded-lg bg-gray-50 px-2.5 py-2 dark:bg-gray-800/60">
                                <p className="mb-0.5 flex items-center gap-1 font-semibold text-gray-700 dark:text-gray-200">
                                    <Icon name="shield-halved" className="text-[10px]" />
                                    O que cada dado da empresa calcula (conferido pelo sistema)
                                </p>
                                <ul className="space-y-0.5">
                                    {Object.entries(block.origins).map(([key, origin]) => (
                                        <li key={key}>
                                            <span className="font-mono text-[10px] text-gray-500">{key}</span>: {origin}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </details>
                )}

                <SaveBar block={block} source={source} />
                <p className="text-[10px] text-gray-400">Cálculo feito pelo sistema com as fórmulas acima: nenhum registro é alterado.</p>
            </div>
        </section>
    );
}
