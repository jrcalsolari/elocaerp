import Icon from '@/Components/Icon';
import { collectLeaves, evaluateCondition, evaluateRule, previewValue } from '@/utils/inboundMapping';
import { useId, useMemo } from 'react';

const EMPTY = { match: 'all', rules: [] };

/**
 * Editor de condição sobre o payload: "quando [campo] [operador] [valor]", com "todas"/"qualquer" e
 * resultado ao vivo contra a amostra recebida.
 */
export default function ConditionBuilder({
    value,
    onChange,
    operators = [],
    matchModes = [],
    samplePayload = null,
    emptyText = 'Sem condição: vale para todo evento.',
    errors = {},
    errorPrefix = '',
}) {
    const listId = useId();
    const condition = value?.rules ? value : EMPTY;
    const leaves = useMemo(() => collectLeaves(samplePayload ?? {}), [samplePayload]);
    const operatorMap = useMemo(() => Object.fromEntries(operators.map((operator) => [operator.value, operator])), [operators]);
    const overall = evaluateCondition(condition, samplePayload);

    const update = (patch) => onChange({ ...condition, ...patch });
    const updateRule = (index, patch) => update({ rules: condition.rules.map((rule, current) => (current === index ? { ...rule, ...patch } : rule)) });
    const addRule = () => update({ rules: [...condition.rules, { path: leaves.find((leaf) => /event|type|status|action|topic/i.test(leaf.key))?.path ?? '', operator: 'equals', value: '' }] });
    const removeRule = (index) => update({ rules: condition.rules.filter((_, current) => current !== index) });

    return (
        <div className="space-y-2">
            <datalist id={listId}>
                {leaves.map((leaf) => (
                    <option key={leaf.path} value={leaf.path}>{previewValue(leaf.value)}</option>
                ))}
            </datalist>

            {condition.rules.length === 0 ? (
                <p className="rounded-lg border border-dashed border-gray-200 px-3 py-2 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">{emptyText}</p>
            ) : (
                <>
                    {condition.rules.length > 1 && (
                        <div className="flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                            Atender a
                            <div className="inline-flex rounded-lg bg-gray-100 p-0.5 dark:bg-gray-800">
                                {matchModes.map((mode) => (
                                    <button
                                        key={mode.value}
                                        type="button"
                                        onClick={() => update({ match: mode.value })}
                                        className={`rounded-md px-2 py-1 font-medium transition ${condition.match === mode.value ? 'bg-white text-indigo-700 shadow-sm dark:bg-gray-900 dark:text-indigo-300' : 'text-gray-500'}`}
                                    >
                                        {mode.label.toLowerCase()}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                    <ul className="space-y-2">
                        {condition.rules.map((rule, index) => {
                            const operator = operatorMap[rule.operator];
                            const matches = samplePayload && rule.path ? evaluateRule(rule, samplePayload) : null;
                            const error = errors[`${errorPrefix}rules.${index}.path`];

                            return (
                                <li key={index} className="flex flex-wrap items-start gap-2 rounded-xl border border-gray-200 bg-white p-2 dark:border-gray-700 dark:bg-gray-900">
                                    <span className="mt-2 w-9 shrink-0 text-center text-[11px] font-semibold uppercase text-gray-400">
                                        {index === 0 ? 'se' : condition.match === 'any' ? 'ou' : 'e'}
                                    </span>
                                    <div className="min-w-[10rem] flex-1">
                                        <input
                                            list={listId}
                                            value={rule.path}
                                            onChange={(event) => updateRule(index, { path: event.target.value })}
                                            placeholder="$.event_name"
                                            className={`w-full rounded-lg border px-2.5 py-1.5 font-mono text-xs focus:border-indigo-400 focus:ring-2 focus:ring-indigo-500/20 dark:bg-gray-950 dark:text-gray-100 ${error ? 'border-rose-300' : 'border-gray-200 dark:border-gray-700'}`}
                                        />
                                        {error && <p className="mt-1 text-[11px] text-rose-600">{error}</p>}
                                    </div>
                                    <select
                                        value={rule.operator}
                                        onChange={(event) => updateRule(index, { operator: event.target.value })}
                                        className="rounded-lg border border-gray-200 py-1.5 pl-2.5 pr-8 text-xs focus:border-indigo-400 focus:ring-2 focus:ring-indigo-500/20 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
                                    >
                                        {operators.map((option) => (
                                            <option key={option.value} value={option.value}>{option.label}</option>
                                        ))}
                                    </select>
                                    {!operator?.valueless && (
                                        <input
                                            value={rule.value ?? ''}
                                            onChange={(event) => updateRule(index, { value: event.target.value })}
                                            placeholder={operator?.list ? 'valor1, valor2' : 'valor'}
                                            className="min-w-[8rem] flex-1 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs focus:border-indigo-400 focus:ring-2 focus:ring-indigo-500/20 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
                                        />
                                    )}
                                    {matches !== null && (
                                        <span
                                            className={`mt-1.5 inline-flex h-5 w-5 items-center justify-center rounded-full text-[10px] ${matches ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-400 dark:bg-gray-800'}`}
                                            title={matches ? 'A amostra atende' : 'A amostra não atende'}
                                        >
                                            <Icon name={matches ? 'check' : 'xmark'} />
                                        </span>
                                    )}
                                    <button type="button" onClick={() => removeRule(index)} className="mt-1 rounded-md p-1.5 text-xs text-gray-400 hover:bg-rose-50 hover:text-rose-600" title="Remover condição">
                                        <Icon name="trash" />
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}

            <div className="flex items-center gap-3">
                <button type="button" onClick={addRule} className="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 hover:text-indigo-500">
                    <Icon name="plus" />
                    Adicionar condição
                </button>
                {overall !== null && (
                    <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium ${overall ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400'}`}>
                        <Icon name={overall ? 'circle-check' : 'circle-minus'} />
                        {overall ? 'A amostra atende' : 'A amostra não atende'}
                    </span>
                )}
            </div>
        </div>
    );
}
