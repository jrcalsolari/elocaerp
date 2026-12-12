import Icon from '@/Components/Icon';
import RangeSlider from '@/Components/Form/RangeSlider';
import { safeEvaluate } from '@/utils/safeExpression';
import { useMemo, useState } from 'react';
import { formatBlockValue } from './format';
import { RecordLinks } from './RecordLink';

function initialInputs(inputs) {
    return Object.fromEntries((inputs ?? []).map((input) => [input.key, Number(input.default)]));
}

function deltaTone(current, simulated, better) {
    if (current === null || simulated === null || current === simulated || ! better) {
        return 'text-gray-500';
    }

    const improved = better === 'higher' ? simulated > current : simulated < current;

    return improved ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400';
}

/**
 * Simulador "e se": fórmulas validadas pelo servidor, recalculadas ao vivo no navegador (sem nova chamada à IA).
 */
export default function SimulatorBlock({ block }) {
    const [values, setValues] = useState(() => initialInputs(block.inputs));
    const variables = useMemo(() => ({ ...(block.baseline ?? {}), ...values }), [block.baseline, values]);
    const outputs = useMemo(() => (block.outputs ?? []).map((output) => ({
        ...output,
        currentValue: output.current ? safeEvaluate(output.current, variables) : null,
        simulatedValue: safeEvaluate(output.simulated, variables),
    })), [block.outputs, variables]);

    return (
        <section className="overflow-hidden rounded-xl border border-indigo-200 bg-white dark:border-indigo-900 dark:bg-gray-900">
            <header className="flex items-center justify-between gap-2 border-b border-indigo-100 bg-indigo-50/60 px-3 py-2 dark:border-indigo-900 dark:bg-indigo-950/40">
                <p className="flex items-center gap-1.5 text-sm font-semibold text-indigo-950 dark:text-indigo-100">
                    <Icon name="calculator" className="text-xs" />
                    {block.title}
                </p>
                <button
                    type="button"
                    onClick={() => setValues(initialInputs(block.inputs))}
                    className="text-[11px] font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-300"
                >
                    Restaurar
                </button>
            </header>

            <div className="space-y-3 p-3">
                <RecordLinks records={block.records} />

                <div className="space-y-3">
                    {(block.inputs ?? []).map((input) => (
                        <RangeSlider
                            key={input.key}
                            label={input.label}
                            min={input.min}
                            max={input.max}
                            step={input.step}
                            value={values[input.key]}
                            valueLabel={formatBlockValue(values[input.key], input.format)}
                            onChange={(value) => setValues((current) => ({ ...current, [input.key]: value }))}
                        />
                    ))}
                </div>

                <div className="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                    <table className="min-w-full text-xs">
                        <thead className="bg-gray-50 text-gray-500 dark:bg-gray-800">
                            <tr>
                                <th className="px-2.5 py-1.5 text-left font-semibold">Indicador</th>
                                <th className="px-2.5 py-1.5 text-right font-semibold">Atual</th>
                                <th className="px-2.5 py-1.5 text-right font-semibold">Simulado</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                            {outputs.map((output) => (
                                <tr key={output.key}>
                                    <td className="px-2.5 py-1.5 text-gray-700 dark:text-gray-200">{output.label}</td>
                                    <td className="px-2.5 py-1.5 text-right tabular-nums text-gray-500">{formatBlockValue(output.currentValue, output.format)}</td>
                                    <td className={`px-2.5 py-1.5 text-right font-semibold tabular-nums ${deltaTone(output.currentValue, output.simulatedValue, output.better)}`}>
                                        {formatBlockValue(output.simulatedValue, output.format)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {block.premises?.length > 0 && (
                    <details className="text-xs text-gray-600 dark:text-gray-300">
                        <summary className="cursor-pointer font-medium text-gray-500">Premissas do cálculo</summary>
                        <ul className="mt-1 list-inside list-disc space-y-0.5">{block.premises.map((item) => <li key={item}>{item}</li>)}</ul>
                    </details>
                )}
                {block.risks?.length > 0 && (
                    <div className="rounded-lg bg-amber-50 px-2.5 py-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                        <p className="font-semibold">Riscos</p>
                        <ul className="list-inside list-disc">{block.risks.map((item) => <li key={item}>{item}</li>)}</ul>
                    </div>
                )}
                {block.alternatives?.length > 0 && (
                    <div className="text-xs text-gray-600 dark:text-gray-300">
                        <p className="font-semibold">Alternativas</p>
                        <ul className="list-inside list-disc">{block.alternatives.map((item) => <li key={item}>{item}</li>)}</ul>
                    </div>
                )}
                {block.recommendation && (
                    <p className="rounded-lg bg-indigo-50/70 px-2.5 py-2 text-xs text-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-100">
                        <Icon name="lightbulb" className="mr-1 text-[10px]" />
                        {block.recommendation}
                    </p>
                )}
                <p className="text-[10px] text-gray-400">Simulação apenas: nenhum registro é alterado.</p>
            </div>
        </section>
    );
}
