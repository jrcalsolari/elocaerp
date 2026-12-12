import Icon from '@/Components/Icon';
import { dropdownEmptyClasses, dropdownOptionClassName, dropdownPanelClasses } from '@/config/formClasses';
import { Combobox, ComboboxButton, ComboboxInput, ComboboxOption, ComboboxOptions } from '@headlessui/react';
import { useMemo, useState } from 'react';

export const FIELD_GROUPS = [
    { key: 'main', label: 'Principais' },
    { key: 'relation', label: 'Relacionamentos' },
    { key: 'custom', label: 'Campos personalizados' },
    { key: 'other', label: 'Todos os campos' },
];

export const TYPE_META = {
    text: { label: 'Texto', icon: 'font' },
    email: { label: 'E-mail', icon: 'at' },
    integer: { label: 'Inteiro', icon: 'hashtag' },
    number: { label: 'Número', icon: 'hashtag' },
    date: { label: 'Data', icon: 'calendar-day' },
    datetime: { label: 'Data e hora', icon: 'clock' },
    boolean: { label: 'Sim/não', icon: 'toggle-on' },
    enum: { label: 'Lista', icon: 'list-ul' },
    reference: { label: 'Relacionamento', icon: 'link' },
};

export function fieldTypeMeta(field) {
    if (field?.reference) {
        return TYPE_META.reference;
    }

    return TYPE_META[field?.type] ?? TYPE_META.text;
}

function normalize(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();
}

const SKIP = { key: '', label: 'Não importar esta coluna' };

/**
 * Combobox pesquisável dos campos do cadastro, agrupado (principais, relacionamentos, personalizados, todos).
 * Campos já usados por outra coluna aparecem desabilitados, com o nome da coluna que os usa.
 */
export default function ImportFieldPicker({ id, value, fields, usedBy = {}, onChange }) {
    const [query, setQuery] = useState('');
    const selected = fields.find((field) => field.key === value) ?? null;

    const groups = useMemo(() => {
        const term = normalize(query.trim());
        const matches = (field) => term === ''
            || normalize(field.label).includes(term)
            || normalize(field.key).includes(term)
            || (field.aliases ?? []).some((alias) => normalize(alias).includes(term));

        return FIELD_GROUPS
            .map((group) => ({ ...group, fields: fields.filter((field) => field.group === group.key && matches(field)) }))
            .filter((group) => group.fields.length > 0);
    }, [fields, query]);

    return (
        <Combobox
            value={selected ?? SKIP}
            by="key"
            onChange={(option) => {
                onChange(option?.key ?? '');
                setQuery('');
            }}
            onClose={() => setQuery('')}
        >
            <div className="relative">
                <ComboboxInput
                    id={id}
                    autoComplete="off"
                    className={`block w-full rounded-lg border py-2 pl-9 pr-9 text-sm shadow-sm transition focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:bg-gray-900 dark:text-gray-100 ${
                        selected
                            ? 'border-indigo-200 bg-indigo-50/40 font-medium text-gray-900 dark:border-indigo-500/40 dark:bg-indigo-500/10'
                            : 'border-gray-300 bg-white text-gray-500 dark:border-gray-700'
                    }`}
                    displayValue={(option) => option?.label ?? ''}
                    placeholder="Buscar campo…"
                    onChange={(event) => setQuery(event.target.value)}
                />
                <Icon
                    name={selected ? fieldTypeMeta(selected).icon : 'ban'}
                    className={`pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs ${selected ? 'text-indigo-500' : 'text-gray-400'}`}
                />
                <ComboboxButton className="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600" aria-label="Abrir campos">
                    <Icon name="chevron-down" className="text-xs" />
                </ComboboxButton>
            </div>

            <ComboboxOptions
                anchor={{ to: 'bottom start', gap: 4 }}
                className={`${dropdownPanelClasses} z-[260] max-h-80 w-[var(--input-width)] min-w-[18rem] overflow-y-auto empty:invisible`}
            >
                <ComboboxOption value={SKIP} className={({ focus }) => `${dropdownOptionClassName({ focus })} italic text-gray-500`}>
                    <Icon name="ban" className="mr-2 text-xs" />
                    Não importar esta coluna
                </ComboboxOption>

                {groups.length === 0 ? <div className={dropdownEmptyClasses}>Nenhum campo encontrado.</div> : null}

                {groups.map((group) => (
                    <div key={group.key}>
                        <div className="sticky top-0 z-10 bg-gray-50 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                            {group.label}
                        </div>
                        {group.fields.map((field) => {
                            const owner = usedBy[field.key];
                            const disabled = Boolean(owner) && field.key !== value;
                            const meta = fieldTypeMeta(field);

                            return (
                                <ComboboxOption
                                    key={field.key}
                                    value={field}
                                    disabled={disabled}
                                    className={({ focus, selected: isSelected }) => `${dropdownOptionClassName({ focus, selected: isSelected })} ${disabled ? 'cursor-not-allowed opacity-50' : ''}`}
                                >
                                    <div className="flex items-start gap-2">
                                        <Icon name={meta.icon} className="mt-0.5 w-4 text-center text-xs text-gray-400" />
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-1.5">
                                                <span className="truncate">{field.label}</span>
                                                {field.required ? <span className="text-red-500" title="Obrigatório">*</span> : null}
                                            </div>
                                            {disabled ? (
                                                <div className="truncate text-xs text-amber-600">Já usado pela coluna “{owner}”</div>
                                            ) : field.description ? (
                                                <div className="truncate text-xs text-gray-500 dark:text-gray-400">{field.description}</div>
                                            ) : null}
                                        </div>
                                    </div>
                                </ComboboxOption>
                            );
                        })}
                    </div>
                ))}
            </ComboboxOptions>
        </Combobox>
    );
}
