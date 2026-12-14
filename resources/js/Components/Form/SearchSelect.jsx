import { Combobox, ComboboxInput, ComboboxOption, ComboboxOptions } from '@headlessui/react';
import {
    dropdownEmptyClasses,
    dropdownOptionClassName,
    dropdownPanelClasses,
    inputClasses,
    inputErrorClasses,
} from '@/config/formClasses';
import { useEffect, useMemo, useRef, useState } from 'react';

/**
 * QA2-X-004: o painel nunca monta milhares de opções de uma vez. Com 2.043 produtos, abrir o campo e digitar a
 * primeira letra montava/desmontava todas as ComboboxOption (registro por opção no Headless UI) e travava a tela
 * por ~20 s. A lista local mostra no máximo este tanto; o resto vem da busca no servidor (debounce) ou do filtro.
 */
export const MAX_VISIBLE_OPTIONS = 50;

function resolveOptionLabel(opt, getOptionLabel) {
    const fromGetter = getOptionLabel?.(opt);
    if (fromGetter) {
        return String(fromGetter);
    }

    return String(opt?.label ?? opt?.name ?? opt?.description ?? '');
}

export default function SearchSelect({
    id,
    value,
    onChange,
    onSelectOption = null,
    options = [],
    placeholder = 'Buscar...',
    hasError = false,
    disabled = false,
    asyncSearch = null,
    getOptionLabel = (opt) => opt.label ?? opt.name ?? String(opt.id),
    getOptionValue = (opt) => opt.id,
    className = '',
    inputClassName = '',
    endAdornment = null,
}) {
    const [query, setQuery] = useState('');
    const [asyncOptions, setAsyncOptions] = useState([]);
    const [loading, setLoading] = useState(false);
    const asyncSearchRef = useRef(asyncSearch);
    const selectedCacheRef = useRef(null);
    asyncSearchRef.current = asyncSearch;

    const selectedFromLists = [...options, ...asyncOptions].find(
        (opt) => String(getOptionValue(opt)) === String(value),
    ) ?? null;

    if (selectedFromLists) {
        selectedCacheRef.current = selectedFromLists;
    } else if (
        selectedCacheRef.current
        && String(getOptionValue(selectedCacheRef.current)) !== String(value)
    ) {
        selectedCacheRef.current = null;
    }

    const selected = selectedFromLists ?? selectedCacheRef.current;
    const trimmedQuery = query.trim();

    useEffect(() => {
        if (!asyncSearchRef.current) {
            return undefined;
        }

        if (trimmedQuery.length < 1) {
            setAsyncOptions([]);
            setLoading(false);

            return undefined;
        }

        setLoading(true);

        const timer = setTimeout(async () => {
            try {
                const results = await asyncSearchRef.current(trimmedQuery);
                setAsyncOptions(Array.isArray(results) ? results : []);
            } finally {
                setLoading(false);
            }
        }, 250);

        return () => clearTimeout(timer);
    }, [trimmedQuery]);

    const { localFiltered, localTotal } = useMemo(() => {
        const needle = trimmedQuery.toLowerCase();
        const matches = [];
        let total = 0;

        for (const opt of options) {
            if (needle !== '' && !resolveOptionLabel(opt, getOptionLabel).toLowerCase().includes(needle)) {
                continue;
            }

            total += 1;

            if (matches.length < MAX_VISIBLE_OPTIONS) {
                matches.push(opt);
            }
        }

        return { localFiltered: matches, localTotal: total };
        // getOptionLabel costuma ser uma função inline: a lista só muda com as opções e a busca.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [options, trimmedQuery]);

    const filtered = asyncSearch
        ? (trimmedQuery.length < 1 ? localFiltered : asyncOptions.slice(0, MAX_VISIBLE_OPTIONS))
        : localFiltered;
    const hiddenCount = filtered === localFiltered ? Math.max(0, localTotal - localFiltered.length) : 0;

    let emptyMessage = 'Nenhum resultado';
    if (asyncSearch && trimmedQuery.length < 1 && localFiltered.length === 0) {
        emptyMessage = 'Digite o código ou a descrição';
    } else if (loading) {
        emptyMessage = 'Buscando...';
    }

    return (
        <Combobox
            as="div"
            immediate
            value={selected}
            disabled={disabled}
            className={`relative ${className}`}
            by={(a, b) => a != null && b != null && String(getOptionValue(a)) === String(getOptionValue(b))}
            onChange={(opt) => {
                if (opt != null && onSelectOption) {
                    onSelectOption(opt);
                }
                onChange(opt == null ? '' : getOptionValue(opt));
                if (opt != null) {
                    setQuery('');
                }
            }}
            onClose={() => setQuery('')}
        >
            <ComboboxInput
                id={id}
                autoComplete="off"
                placeholder={placeholder}
                aria-invalid={hasError || undefined}
                displayValue={(opt) => {
                    if (query !== '') {
                        return query;
                    }

                    return opt ? resolveOptionLabel(opt, getOptionLabel) : '';
                }}
                onFocus={(event) => {
                    if (selected && query === '') {
                        event.target.select();
                    }
                }}
                onChange={(event) => {
                    const nextQuery = event.target.value;
                    setQuery(nextQuery);

                    if (selected) {
                        const selectedLabel = resolveOptionLabel(selected, getOptionLabel);

                        if (nextQuery !== selectedLabel) {
                            onChange('');
                        }
                    }
                }}
                className={`${inputClasses} ${hasError ? inputErrorClasses : ''} ${inputClassName}`}
            />
            {endAdornment && (
                <div className="absolute inset-y-0 right-0 z-10 flex items-center pr-1">
                    {endAdornment}
                </div>
            )}
            <ComboboxOptions
                modal={false}
                anchor={{ to: 'bottom start', gap: 4, padding: 8 }}
                className={`${dropdownPanelClasses} w-[var(--input-width)]`}
            >
                {loading && (
                    <div className={dropdownEmptyClasses}>Buscando...</div>
                )}
                {!loading && filtered.length === 0 && (
                    <div className={dropdownEmptyClasses}>{emptyMessage}</div>
                )}
                {!loading && filtered.filter((opt) => resolveOptionLabel(opt, getOptionLabel) !== '').map((opt) => {
                    const optValue = getOptionValue(opt);
                    const label = resolveOptionLabel(opt, getOptionLabel);

                    return (
                        <ComboboxOption
                            key={String(optValue)}
                            value={opt}
                            className={dropdownOptionClassName}
                        >
                            {label}
                        </ComboboxOption>
                    );
                })}
                {!loading && hiddenCount > 0 && (
                    <div className={dropdownEmptyClasses}>
                        {`Mais ${hiddenCount} ${hiddenCount === 1 ? 'opção' : 'opções'}: digite o código ou a descrição para encontrar.`}
                    </div>
                )}
            </ComboboxOptions>
        </Combobox>
    );
}
