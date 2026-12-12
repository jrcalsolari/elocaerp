import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import { useTriggerCatalog } from '@/Components/Automation/TriggerCatalogContext';
import {
    dropdownEmptyClasses,
    dropdownOptionClassName,
    dropdownPanelClasses,
    inputClasses,
    inputErrorClasses,
} from '@/config/formClasses';
import { Combobox, ComboboxButton, ComboboxInput, ComboboxOption, ComboboxOptions } from '@headlessui/react';
import { useMemo, useState } from 'react';

function normalizeQuery(query) {
    return query.trim().toLowerCase();
}

function matchesEvent(event, groupTitle, query) {
    if (!query) {
        return true;
    }

    return (
        event.label.toLowerCase().includes(query)
        || event.value.toLowerCase().includes(query)
        || groupTitle.toLowerCase().includes(query)
    );
}

/**
 * Seletor único de evento de gatilho (Combobox com grupos e busca).
 */
export default function TriggerEventSelect({
    events = [],
    onChange,
    errors = {},
    label = 'Evento do fluxo',
    allowEmpty = true,
}) {
    const { eventGroups, eventLabels } = useTriggerCatalog();
    const [query, setQuery] = useState('');

    const catalog = useMemo(
        () =>
            eventGroups.flatMap((group) =>
                (group.events ?? []).map((event) => ({
                    ...event,
                    groupTitle: group.title,
                })),
            ),
        [eventGroups],
    );

    const selectedKey = Array.isArray(events) && events.length > 0 ? events[0] : '';
    const selected =
        catalog.find((item) => item.value === selectedKey)
        ?? (selectedKey
            ? {
                  value: selectedKey,
                  label: eventLabels?.[selectedKey] ?? selectedKey,
                  groupTitle: '',
              }
            : null);

    const filteredGroups = useMemo(() => {
        const q = normalizeQuery(query);

        return eventGroups
            .map((group) => {
                const items = (group.events ?? []).filter((event) => matchesEvent(event, group.title, q));

                return items.length ? { title: group.title, events: items } : null;
            })
            .filter(Boolean);
    }, [eventGroups, query]);

    const resultCount = filteredGroups.reduce((sum, group) => sum + group.events.length, 0);

    const hasError = Boolean(errors['trigger_config.events'] || errors['trigger_config.events.0']);

    const commit = (option) => {
        onChange(option?.value ? [option.value] : []);
        setQuery('');
    };

    return (
        <div className="space-y-3">
            <InputLabel value={label} />

            {selected && (
                <SelectedEventCard
                    selected={selected}
                    allowEmpty={allowEmpty}
                    onClear={() => commit(null)}
                />
            )}

            <Combobox
                as="div"
                immediate
                nullable
                value={selected}
                by={(a, b) => a?.value === b?.value}
                onChange={(option) => commit(option)}
                onClose={() => setQuery('')}
                className="relative"
            >
                <div className="relative flex items-center gap-2">
                    <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-gray-400">
                        <i className="fa-solid fa-magnifying-glass text-xs" aria-hidden />
                    </span>
                    <ComboboxInput
                        autoComplete="off"
                        placeholder={selected ? 'Buscar outro evento…' : 'Buscar por tabela, ação ou área do sistema…'}
                        aria-invalid={hasError || undefined}
                        aria-describedby="trigger-event-select-hint"
                        displayValue={(opt) => {
                            if (query !== '') {
                                return query;
                            }

                            return opt && !selected ? opt.label : '';
                        }}
                        onChange={(event) => {
                            const next = event.target.value;
                            setQuery(next);

                            if (selected && next !== selected.label) {
                                onChange([]);
                            }
                        }}
                        className={`${inputClasses} w-full py-2.5 pl-9 pr-10 ${hasError ? inputErrorClasses : ''}`}
                    />
                    <ComboboxButton
                        type="button"
                        className="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
                        aria-label="Abrir lista de eventos"
                    >
                        <i className="fa-solid fa-chevron-down text-[10px]" aria-hidden />
                    </ComboboxButton>
                </div>

                <ComboboxOptions
                    modal={false}
                    anchor={{ to: 'bottom start', gap: 6, padding: 8 }}
                    className={`${dropdownPanelClasses} max-h-[min(22rem,50vh)] w-[var(--input-width)] [--anchor-max-height:min(22rem,50vh)]`}
                >
                    {resultCount === 0 ? (
                        <div className={dropdownEmptyClasses}>
                            {query.trim() ? (
                                <>
                                    Nenhum evento para &quot;{query.trim()}&quot;. Tente outro termo ou a chave técnica
                                    (ex.: <span className="font-mono text-xs">partner.created</span>).
                                </>
                            ) : (
                                'Nenhum evento no catálogo.'
                            )}
                        </div>
                    ) : (
                        <div className="py-1">
                            {allowEmpty && (
                                <ComboboxOption
                                    value={null}
                                    className={({ focus, selected: isSelected }) =>
                                        dropdownOptionClassName({ focus, selected: isSelected })
                                    }
                                >
                                    <span className="text-gray-500 dark:text-gray-400">Sem evento (só agenda depois)</span>
                                </ComboboxOption>
                            )}
                            {filteredGroups.map((group) => (
                                <div key={group.title} role="presentation">
                                    <p className="sticky top-0 z-[1] border-b border-gray-100 bg-gray-50/95 px-3 py-1.5 text-[10px] font-semibold uppercase tracking-wide text-gray-500 backdrop-blur-sm dark:border-gray-700 dark:bg-gray-900/95 dark:text-gray-400">
                                        {group.title}
                                    </p>
                                    {group.events.map((event) => (
                                        <ComboboxOption
                                            key={event.value}
                                            value={{
                                                value: event.value,
                                                label: event.label,
                                                groupTitle: group.title,
                                            }}
                                            className={({ focus, selected: isSelected }) =>
                                                `${dropdownOptionClassName({ focus, selected: isSelected })} flex items-center gap-2`
                                            }
                                        >
                                            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                <span className="truncate font-medium">{event.label}</span>
                                                <span className="truncate font-mono text-[10px] text-gray-400 dark:text-gray-500">
                                                    {event.value}
                                                </span>
                                            </span>
                                            {selectedKey === event.value && (
                                                <i
                                                    className="fa-solid fa-check ml-auto shrink-0 text-indigo-600 dark:text-indigo-400"
                                                    aria-hidden
                                                />
                                            )}
                                        </ComboboxOption>
                                    ))}
                                </div>
                            ))}
                        </div>
                    )}
                </ComboboxOptions>
            </Combobox>

            <p id="trigger-event-select-hint" className="text-[11px] leading-relaxed text-gray-500 dark:text-gray-400">
                Um evento por fluxo. Use a busca para filtrar por nome da tabela (ex.: parceiro), ação (criado,
                alterado) ou área (comercial, financeiro). Varredura e horários ficam na agenda do gatilho.
            </p>

            <InputError message={errors['trigger_config.events'] || errors['trigger_config.events.0']} className="mt-1" />

            {Array.isArray(events) && events.length > 1 && (
                <p className="rounded-lg border border-amber-200/80 bg-amber-50/80 px-2.5 py-1.5 text-xs text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">
                    Este fluxo tinha mais de um evento legado; ao salvar, permanece apenas o selecionado.
                </p>
            )}
        </div>
    );
}

function SelectedEventCard({ selected, allowEmpty, onClear }) {
    return (
        <div className="flex items-start gap-3 rounded-xl border border-indigo-200/80 bg-gradient-to-r from-indigo-50/90 to-white px-3 py-2.5 dark:border-indigo-900/60 dark:from-indigo-950/40 dark:to-gray-900/80">
            <span className="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-200">
                <i className="fa-solid fa-bolt text-sm" aria-hidden />
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold text-gray-900 dark:text-white">{selected.label}</p>
                {selected.groupTitle ? (
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{selected.groupTitle}</p>
                ) : null}
                <p className="mt-1 font-mono text-[10px] text-gray-400 dark:text-gray-500">{selected.value}</p>
            </div>
            {allowEmpty && (
                <button
                    type="button"
                    className="shrink-0 rounded-lg px-2 py-1 text-xs font-medium text-gray-500 hover:bg-gray-100 hover:text-gray-800 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                    onClick={onClear}
                >
                    Limpar
                </button>
            )}
        </div>
    );
}