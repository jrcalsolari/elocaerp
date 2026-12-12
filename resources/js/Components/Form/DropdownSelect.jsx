import { Listbox, ListboxButton, ListboxOption, ListboxOptions } from '@headlessui/react';
import {
    dropdownEmptyClasses,
    dropdownOptionClassName,
    dropdownPanelClasses,
    inputClasses,
    inputErrorClasses,
    selectEmptyLabel,
} from '@/config/formClasses';

function resolveOptionLabel(opt, getOptionLabel) {
    const fromGetter = getOptionLabel?.(opt);
    if (fromGetter) {
        return String(fromGetter);
    }

    return String(opt?.label ?? opt?.name ?? opt?.description ?? '');
}

function toSelectValue(value) {
    if (value == null) {
        return '';
    }

    return String(value);
}

export default function DropdownSelect({
    id,
    value,
    onChange,
    options = [],
    hasError = false,
    disabled = false,
    allowEmpty = false,
    required = false,
    emptyLabel = null,
    getOptionLabel = (opt) => opt.label ?? opt.name ?? String(opt.id ?? opt.value),
    getOptionValue = (opt) => opt.value ?? opt.id,
    renderOption = null,
    renderValue = null,
    className = '',
    buttonClassName = '',
    optionsClassName = '',
    endAdornment = null,
}) {
    const resolvedEmptyLabel = selectEmptyLabel(allowEmpty, emptyLabel, required);
    const current = toSelectValue(value);
    const selected = options.find((opt) => toSelectValue(getOptionValue(opt)) === current) ?? null;
    const selectedLabel = selected ? resolveOptionLabel(selected, getOptionLabel) : '';
    const displayLabel = selectedLabel || resolvedEmptyLabel;

    return (
        <Listbox
            as="div"
            value={current}
            disabled={disabled}
            invalid={hasError}
            className={`relative ${className}`}
            onChange={(next) => onChange(next ?? '')}
        >
            <ListboxButton
                id={id}
                aria-invalid={hasError || undefined}
                className={`${inputClasses} ${hasError ? inputErrorClasses : ''} flex w-full items-center gap-2 text-left disabled:cursor-not-allowed disabled:opacity-60 ${buttonClassName}`}
            >
                {({ open }) => (
                    <>
                        {renderValue && selected ? (
                            <span className="flex min-w-0 flex-1 items-center gap-2">
                                {renderValue(selected)}
                            </span>
                        ) : (
                            <span className={`min-w-0 flex-1 truncate ${selectedLabel ? '' : 'text-gray-400 dark:text-gray-500'}`}>
                                {displayLabel}
                            </span>
                        )}
                        <i
                            className={`fa-solid fa-chevron-down text-[10px] text-gray-400 transition duration-150 ${open ? 'rotate-180' : ''}`}
                            aria-hidden
                        />
                    </>
                )}
            </ListboxButton>
            {endAdornment && (
                <div className="absolute inset-y-0 right-0 z-10 flex items-center pr-1">
                    {endAdornment}
                </div>
            )}
            <ListboxOptions
                modal={false}
                anchor={{ to: 'bottom start', gap: 4, padding: 8 }}
                className={`${dropdownPanelClasses} ${optionsClassName || 'w-[var(--button-width)]'}`}
            >
                {allowEmpty && (
                    <ListboxOption value="" className={dropdownOptionClassName}>
                        {resolvedEmptyLabel}
                    </ListboxOption>
                )}
                {options.length === 0 && !allowEmpty && (
                    <div className={dropdownEmptyClasses}>Nenhuma opção</div>
                )}
                {options.map((opt) => {
                    const optValue = toSelectValue(getOptionValue(opt));
                    const label = resolveOptionLabel(opt, getOptionLabel);

                    return (
                        <ListboxOption key={optValue || label} value={optValue} className={dropdownOptionClassName}>
                            {renderOption ? (
                                <span className="flex min-w-0 items-center gap-2">
                                    {renderOption(opt)}
                                </span>
                            ) : (
                                label
                            )}
                        </ListboxOption>
                    );
                })}
            </ListboxOptions>
        </Listbox>
    );
}
