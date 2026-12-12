import { Combobox, ComboboxInput, ComboboxOption, ComboboxOptions } from '@headlessui/react';
import {
    dropdownEmptyClasses,
    dropdownOptionClassName,
    dropdownPanelClasses,
    inputClasses,
    inputErrorClasses,
} from '@/config/formClasses';
import { useEffect, useRef, useState } from 'react';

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

    const localFiltered = options.filter((opt) =>
        resolveOptionLabel(opt, getOptionLabel).toLowerCase().includes(trimmedQuery.toLowerCase()),
    );

    const filtered = asyncSearch
        ? (trimmedQuery.length < 1 ? localFiltered : asyncOptions)
        : localFiltered;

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
            </ComboboxOptions>
        </Combobox>
    );
}
