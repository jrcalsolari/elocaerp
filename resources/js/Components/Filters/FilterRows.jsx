import SearchableScrollPanel from '@/Components/SearchableScrollPanel';
import SearchSelect from '@/Components/Form/SearchSelect';
import useClickOutside from '@/hooks/useClickOutside';
import { lookupEntityFor, lookupSearch } from '@/filters/lookupSearch';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    defaultValueForOperator,
    fieldType,
    isBetweenOp,
    isEmptyOp,
    isMonthOp,
    isMultiOp,
    operatorLabel,
    operatorsFor,
} from '@/filters/schema';
import { MONTH_OPTIONS } from '@/utils/monthOptions';
import {
    rowsFromTql,
    rowsToTql,
} from '@/filters/useTqlBuilder';

export default function FilterRows({ schema, fieldLabels = {}, value = '', onChange }) {
    const initialRows = rowsFromTql(value, schema);
    const [activeFields, setActiveFields] = useState(() => initialRows.map((row) => row.field));
    const [operators, setOperators] = useState(() => Object.fromEntries(
        initialRows.map((row) => [row.field, row.operator]),
    ));
    const [values, setValues] = useState(() => Object.fromEntries(
        initialRows.map((row) => [row.field, row.value]),
    ));
    const [showAddMenu, setShowAddMenu] = useState(false);
    const [lookupSeedOptions, setLookupSeedOptions] = useState({});
    const seededLookupsRef = useRef(new Set());
    const addFilterMenuRef = useRef(null);
    const skipEmitRef = useRef(true);

    useClickOutside(addFilterMenuRef, () => setShowAddMenu(false), showAddMenu);

    useEffect(() => {
        activeFields.forEach((field) => {
            const entity = lookupEntityFor(field, schema);
            const currentValue = values[field];
            const seedKey = `${field}:${currentValue ?? ''}`;

            if (! entity || ! currentValue || seededLookupsRef.current.has(seedKey)) {
                return;
            }

            seededLookupsRef.current.add(seedKey);

            lookupSearch(entity, String(currentValue)).then((results) => {
                if (results.length === 0) {
                    return;
                }

                setLookupSeedOptions((prev) => ({ ...prev, [field]: results }));
            });
        });
    }, [activeFields, values, schema]);

    const remainingFields = useMemo(
        () =>
            (schema?.conditionFields || []).filter(
                (f) => !activeFields.includes(f.key),
            ),
        [schema, activeFields],
    );

    useEffect(() => {
        const rows = activeFields.map((field) => ({
            field,
            operator: operators[field],
            value: values[field],
        }));
        const nextTql = rowsToTql(rows);

        if (skipEmitRef.current) {
            skipEmitRef.current = false;

            return;
        }

        onChange?.(nextTql);
    }, [activeFields, operators, values, onChange]);

    const addField = (key) => {
        const ops = operatorsFor(key, schema);
        const firstOp = ops[0];
        setActiveFields((prev) => [...prev, key]);
        setOperators((prev) => ({ ...prev, [key]: firstOp }));
        setValues((prev) => ({ ...prev, [key]: defaultValueForOperator(firstOp) }));
        setShowAddMenu(false);
    };

    const removeField = (key) => {
        setActiveFields((prev) => prev.filter((f) => f !== key));
    };

    const labelFor = (key) => fieldLabels[key] || key;

    const renderValueInput = (field) => {
        const op = operators[field];
        if (isEmptyOp(op)) {
            return null;
        }

        const type = fieldType(field, schema);
        const options = schema?.values?.[field] || [];

        if (type === 'bool') {
            return (
                <select
                    className="w-full rounded border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                    value={values[field] || ''}
                    onChange={(e) =>
                        setValues((prev) => ({ ...prev, [field]: e.target.value }))
                    }
                >
                    <option value="">Selecione</option>
                    <option value="true">Sim</option>
                    <option value="false">Não</option>
                </select>
            );
        }

        if (type === 'select' || type === 'relation') {
            const lookupEntity = lookupEntityFor(field, schema);

            if (lookupEntity && ! isMultiOp(op)) {
                return (
                    <SearchSelect
                        value={values[field] || ''}
                        onChange={(val) =>
                            setValues((prev) => ({ ...prev, [field]: val }))
                        }
                        options={lookupSeedOptions[field] || []}
                        placeholder="Digite o número do documento..."
                        asyncSearch={(query) => lookupSearch(lookupEntity, query)}
                        getOptionLabel={(opt) => opt.label ?? opt.name ?? String(opt.id)}
                        getOptionValue={(opt) => opt.id}
                        className="min-w-48"
                    />
                );
            }

            if (isMultiOp(op)) {
                return (
                    <select
                        multiple
                        className="w-full rounded border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                        value={values[field] || []}
                        onChange={(e) =>
                            setValues((prev) => ({
                                ...prev,
                                [field]: Array.from(e.target.selectedOptions).map(
                                    (o) => o.value,
                                ),
                            }))
                        }
                    >
                        {options.map((opt) => (
                            <option key={opt.id} value={opt.id}>
                                {opt.name}
                            </option>
                        ))}
                    </select>
                );
            }

            return (
                <select
                    className="w-full rounded border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                    value={values[field] || ''}
                    onChange={(e) =>
                        setValues((prev) => ({ ...prev, [field]: e.target.value }))
                    }
                >
                    <option value="">Selecione</option>
                    {options.map((opt) => (
                        <option key={opt.id} value={opt.id}>
                            {opt.name}
                        </option>
                    ))}
                </select>
            );
        }

        if (type === 'date') {
            if (isMonthOp(op)) {
                return (
                    <select
                        className="min-w-[10rem] rounded border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                        value={values[field] || ''}
                        onChange={(e) =>
                            setValues((prev) => ({ ...prev, [field]: e.target.value }))
                        }
                    >
                        <option value="">Selecione o mês</option>
                        {MONTH_OPTIONS.map((opt) => (
                            <option key={opt.value} value={opt.value}>
                                {opt.label}
                            </option>
                        ))}
                    </select>
                );
            }

            if (isBetweenOp(op)) {
                const range = values[field] || { from: '', to: '' };

                return (
                    <div className="flex shrink-0 items-end gap-2">
                        <label className="block">
                            <span className="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">De</span>
                            <input
                                type="date"
                                className="block w-[11.5rem] rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                                value={range.from || ''}
                                onChange={(e) =>
                                    setValues((prev) => ({
                                        ...prev,
                                        [field]: { ...range, from: e.target.value },
                                    }))
                                }
                            />
                        </label>
                        <label className="block">
                            <span className="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">Até</span>
                            <input
                                type="date"
                                className="block w-[11.5rem] rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                                value={range.to || ''}
                                onChange={(e) =>
                                    setValues((prev) => ({
                                        ...prev,
                                        [field]: { ...range, to: e.target.value },
                                    }))
                                }
                            />
                        </label>
                    </div>
                );
            }

            return (
                <input
                    type="date"
                    className="w-full rounded border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                    value={values[field] || ''}
                    onChange={(e) =>
                        setValues((prev) => ({ ...prev, [field]: e.target.value }))
                    }
                />
            );
        }

        if (type === 'number') {
            if (isBetweenOp(op)) {
                const range = values[field] || { from: '', to: '' };

                return (
                    <div className="flex shrink-0 items-end gap-2">
                        <label className="block">
                            <span className="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">De</span>
                            <input
                                type="number"
                                step="any"
                                placeholder="Mínimo"
                                className="block w-36 rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                                value={range.from ?? ''}
                                onChange={(e) =>
                                    setValues((prev) => ({
                                        ...prev,
                                        [field]: { ...range, from: e.target.value },
                                    }))
                                }
                            />
                        </label>
                        <label className="block">
                            <span className="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">Até</span>
                            <input
                                type="number"
                                step="any"
                                placeholder="Máximo"
                                className="block w-36 rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                                value={range.to ?? ''}
                                onChange={(e) =>
                                    setValues((prev) => ({
                                        ...prev,
                                        [field]: { ...range, to: e.target.value },
                                    }))
                                }
                            />
                        </label>
                    </div>
                );
            }

            return (
                <input
                    type="number"
                    step="any"
                    className="w-full rounded border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                    value={values[field] || ''}
                    onChange={(e) =>
                        setValues((prev) => ({ ...prev, [field]: e.target.value }))
                    }
                />
            );
        }

        return (
            <input
                type="text"
                className="w-full rounded border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                value={values[field] || ''}
                onChange={(e) =>
                    setValues((prev) => ({ ...prev, [field]: e.target.value }))
                }
            />
        );
    };

    return (
        <div className="space-y-2">
            {activeFields.length === 0 && (
                <p className="py-2 text-sm text-gray-400">Nenhum filtro aplicado.</p>
            )}

            {activeFields.map((field) => {
                const type = fieldType(field, schema);
                const between = isBetweenOp(operators[field]);

                return (
                    <div
                        key={field}
                        className="border-b border-gray-100 py-2 last:border-0 dark:border-gray-700"
                    >
                        <div className={`flex flex-nowrap gap-2 ${between ? 'items-end' : 'items-center'}`}>
                            <span className="shrink-0 whitespace-nowrap text-sm font-medium text-gray-700 dark:text-gray-200">
                                {labelFor(field)}
                            </span>
                            <select
                                className="w-40 shrink-0 rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700"
                                value={operators[field]}
                                onChange={(e) => {
                                    const op = e.target.value;
                                    setOperators((prev) => ({
                                        ...prev,
                                        [field]: op,
                                    }));
                                    setValues((prev) => ({
                                        ...prev,
                                        [field]: defaultValueForOperator(op),
                                    }));
                                }}
                            >
                                {operatorsFor(field, schema).map((op) => (
                                    <option key={op} value={op}>
                                        {operatorLabel(op, type)}
                                    </option>
                                ))}
                            </select>
                            {!isEmptyOp(operators[field]) && (
                                <div className={between ? 'shrink-0' : 'min-w-40 flex-1'}>
                                    {renderValueInput(field)}
                                </div>
                            )}
                            <button
                                type="button"
                                className="shrink-0 rounded p-1 text-gray-400 hover:bg-red-50 hover:text-red-500 dark:hover:bg-red-950/40"
                                onClick={() => removeField(field)}
                                title="Remover filtro"
                            >
                                ×
                            </button>
                        </div>
                    </div>
                );
            })}

            <div className="flex items-center justify-between pt-2">
                <div className="relative" ref={addFilterMenuRef}>
                    {remainingFields.length > 0 && (
                        <>
                            <button
                                type="button"
                                className="text-sm text-indigo-600 hover:underline"
                                onClick={() => setShowAddMenu((v) => !v)}
                            >
                                + Adicionar filtro
                            </button>
                            {showAddMenu && (
                                <div className="absolute z-20 mt-1 w-72 rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-600 dark:bg-gray-800">
                                    <SearchableScrollPanel
                                        items={remainingFields}
                                        getLabel={(field) => labelFor(field.key)}
                                        getKey={(field) => field.key}
                                        searchPlaceholder="Pesquisar campo..."
                                        open={showAddMenu}
                                        maxHeightClass="max-h-64"
                                    >
                                        {(filteredFields) =>
                                            filteredFields.map((f) => (
                                                <button
                                                    key={f.key}
                                                    type="button"
                                                    className="block w-full px-3 py-2 text-left text-sm hover:bg-gray-50 dark:hover:bg-gray-700"
                                                    onClick={() => addField(f.key)}
                                                >
                                                    <span className="block truncate">{labelFor(f.key)}</span>
                                                </button>
                                            ))
                                        }
                                    </SearchableScrollPanel>
                                </div>
                            )}
                        </>
                    )}
                </div>
                {activeFields.length > 0 && (
                    <button
                        type="button"
                        className="text-sm text-gray-500 hover:underline"
                        onClick={() => {
                            setActiveFields([]);
                            setOperators({});
                            setValues({});
                        }}
                    >
                        Limpar tudo
                    </button>
                )}
            </div>
        </div>
    );
}
