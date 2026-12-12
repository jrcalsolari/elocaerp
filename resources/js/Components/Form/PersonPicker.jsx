import { Listbox, ListboxButton, ListboxOption, ListboxOptions } from '@headlessui/react';
import {
    dropdownEmptyClasses,
    dropdownPanelClasses,
    inputErrorClasses,
    inputClasses,
} from '@/config/formClasses';
import { useMemo, useState } from 'react';

function personInitials(name) {
    const parts = String(name || '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function personLabel(person) {
    return person?.name || person?.label || '';
}

function personSecondary(person) {
    return person?.document || person?.email || person?.phone || '';
}

function Avatar({ name, size = 'md' }) {
    const classes = size === 'sm'
        ? 'h-5 w-5 text-[9px]'
        : 'h-8 w-8 text-xs';

    return (
        <span
            className={`inline-flex shrink-0 items-center justify-center rounded-full bg-indigo-100 font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300 ${classes}`}
            aria-hidden
        >
            {personInitials(name)}
        </span>
    );
}

function PersonRow({ person }) {
    const name = personLabel(person);
    const secondary = personSecondary(person);

    return (
        <span className="flex min-w-0 items-center gap-2.5">
            <Avatar name={name} />
            <span className="min-w-0 flex-1 text-left">
                <span className="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{name}</span>
                {secondary ? (
                    <span className="block truncate text-xs text-gray-500 dark:text-gray-400">{secondary}</span>
                ) : null}
            </span>
        </span>
    );
}

export default function PersonPicker({
    value,
    onChange,
    options = [],
    extraPeople = [],
    allowEmpty = true,
    disabled = false,
    hasError = false,
    placeholder = 'Selecionar',
    emptyLabel = 'Nenhum',
    searchPlaceholder = 'Filtrar...',
    createLabel = 'Cadastrar',
    onCreate,
    onEdit,
    id,
}) {
    const [query, setQuery] = useState('');

    const people = useMemo(() => {
        const byId = new Map();

        [...options, ...extraPeople].forEach((person) => {
            const idValue = person?.id;

            if (idValue == null || idValue === '') {
                return;
            }

            byId.set(String(idValue), person);
        });

        return [...byId.values()];
    }, [options, extraPeople]);

    const selected = people.find((person) => String(person.id) === String(value)) ?? null;
    const normalizedQuery = query.trim().toLowerCase();
    const filtered = normalizedQuery
        ? people.filter((person) => {
            const haystack = `${personLabel(person)} ${personSecondary(person)}`.toLowerCase();

            return haystack.includes(normalizedQuery);
        })
        : people;

    return (
        <Listbox
            as="div"
            value={value ?? ''}
            disabled={disabled}
            className="relative"
            onChange={(next) => {
                setQuery('');
                onChange(next ?? '');
            }}
        >
            {({ open }) => (
                <>
                    <div className="relative">
                        <ListboxButton
                            id={id}
                            aria-invalid={hasError || undefined}
                            className={`${inputClasses} ${hasError ? inputErrorClasses : ''} ${selected ? '!pr-[4.75rem]' : ''} flex w-full items-center gap-2 text-left disabled:cursor-not-allowed disabled:opacity-60`}
                        >
                            {selected ? (
                                <span className="flex min-w-0 flex-1 items-center gap-2">
                                    <Avatar name={personLabel(selected)} size="sm" />
                                    <span className="truncate">{personLabel(selected)}</span>
                                </span>
                            ) : (
                                <span className="flex min-w-0 flex-1 items-center gap-2 text-gray-400 dark:text-gray-500">
                                    <span className="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-700">
                                        <i className="fa-solid fa-user text-[8px]" aria-hidden />
                                    </span>
                                    <span className="truncate">{placeholder}</span>
                                </span>
                            )}
                            <i
                                className={`fa-solid fa-chevron-down text-[10px] text-gray-400 transition duration-150 ${open ? 'rotate-180' : ''}`}
                                aria-hidden
                            />
                        </ListboxButton>
                        {selected && !disabled && (
                            <div className="absolute inset-y-0 right-0 z-10 flex items-center pr-1">
                                {onEdit && (
                                    <button
                                        type="button"
                                        className="inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-indigo-600 dark:hover:bg-gray-700 dark:hover:text-indigo-400"
                                        aria-label="Editar"
                                        title="Editar"
                                        onMouseDown={(event) => event.preventDefault()}
                                        onClick={onEdit}
                                    >
                                        <i className="fa-solid fa-pen text-[10px]" aria-hidden />
                                    </button>
                                )}
                                {allowEmpty && (
                                    <button
                                        type="button"
                                        className="inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                                        aria-label="Limpar"
                                        title="Limpar"
                                        onMouseDown={(event) => event.preventDefault()}
                                        onClick={() => onChange('')}
                                    >
                                        <i className="fa-solid fa-xmark text-xs" aria-hidden />
                                    </button>
                                )}
                            </div>
                        )}
                    </div>

                    <ListboxOptions
                        modal={false}
                        anchor={{ to: 'bottom start', gap: 4, padding: 8 }}
                        className={`${dropdownPanelClasses} w-[var(--button-width)] min-w-72`}
                    >
                        {people.length > 4 && (
                            <div className="sticky top-0 z-10 border-b border-gray-100 bg-white px-2 py-2 dark:border-gray-700 dark:bg-gray-800">
                                <div className="relative">
                                    <i className="fa-solid fa-magnifying-glass pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-[10px] text-gray-400" aria-hidden />
                                    <input
                                        type="search"
                                        value={query}
                                        placeholder={searchPlaceholder}
                                        className="w-full rounded-md border border-gray-200 bg-gray-50 py-1.5 pl-7 pr-2 text-sm text-gray-900 outline-none placeholder:text-gray-400 focus:border-indigo-400 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                                        onChange={(event) => setQuery(event.target.value)}
                                        onKeyDown={(event) => event.stopPropagation()}
                                    />
                                </div>
                            </div>
                        )}

                        {allowEmpty && (
                            <ListboxOption value="" className="cursor-pointer px-3 py-2 text-sm text-gray-500 hover:bg-gray-50 dark:text-gray-400 dark:hover:bg-gray-700">
                                {emptyLabel}
                            </ListboxOption>
                        )}

                        {filtered.length === 0 && (
                            <div className={dropdownEmptyClasses}>
                                {people.length === 0 ? 'Nenhum cadastrado ainda.' : 'Nenhum resultado.'}
                            </div>
                        )}

                        {filtered.map((person) => (
                            <ListboxOption
                                key={String(person.id)}
                                value={person.id}
                                className={({ focus, selected }) =>
                                    [
                                        'cursor-pointer px-3 py-2',
                                        focus || selected
                                            ? 'bg-indigo-50 dark:bg-indigo-950/60'
                                            : 'hover:bg-gray-50 dark:hover:bg-gray-700/80',
                                    ].join(' ')
                                }
                            >
                                <PersonRow person={person} />
                            </ListboxOption>
                        ))}

                        {onCreate && (
                            <div className="border-t border-gray-100 p-1 dark:border-gray-700">
                                <button
                                    type="button"
                                    className="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm font-medium text-indigo-700 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-950/50"
                                    onMouseDown={(event) => event.preventDefault()}
                                    onClick={onCreate}
                                >
                                    <i className="fa-solid fa-plus text-xs" aria-hidden />
                                    {createLabel}
                                </button>
                            </div>
                        )}
                    </ListboxOptions>
                </>
            )}
        </Listbox>
    );
}
