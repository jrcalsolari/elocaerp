import { Listbox, ListboxButton, ListboxOption, ListboxOptions } from '@headlessui/react';
import FlagIcon from '@/Components/Form/FlagIcon';
import {
    dropdownOptionClassName,
    dropdownPanelClasses,
    inputClasses,
    inputErrorClasses,
} from '@/config/formClasses';
import {
    DEFAULT_WHATSAPP_COUNTRY_CODE,
    WHATSAPP_COUNTRIES,
    findWhatsAppCountryByDialCode,
} from '@/config/whatsappCountries';
import { countryFlagUrl } from '@/utils/flagAssets';

function formatDialCode(dialCode) {
    return `+${String(dialCode ?? '').replace(/\s+/g, '')}`;
}

export default function WhatsAppDdiSelect({
    id,
    value,
    onChange,
    hasError = false,
    className = '',
}) {
    const current = String(value || DEFAULT_WHATSAPP_COUNTRY_CODE).replace(/\s+/g, '');
    const selected = findWhatsAppCountryByDialCode(current);

    return (
        <Listbox
            as="div"
            value={current}
            className={`relative ${className}`}
            onChange={(next) => onChange?.(String(next ?? DEFAULT_WHATSAPP_COUNTRY_CODE))}
        >
            <ListboxButton
                id={id}
                aria-invalid={hasError || undefined}
                aria-label={selected ? `DDI ${selected.name}` : 'DDI do WhatsApp'}
                title={selected?.name}
                className={`${inputClasses} ${hasError ? inputErrorClasses : ''} flex w-full items-center justify-center gap-1.5 !px-2 font-medium tabular-nums`}
            >
                <FlagIcon
                    src={countryFlagUrl(selected?.code)}
                    code={selected?.code}
                    title={selected?.name}
                />
                <span className="whitespace-nowrap">{formatDialCode(current)}</span>
            </ListboxButton>
            <ListboxOptions
                modal={false}
                anchor={{ to: 'bottom start', gap: 4, padding: 8 }}
                className={`${dropdownPanelClasses} min-w-[14rem]`}
            >
                {WHATSAPP_COUNTRIES.map((country) => (
                    <ListboxOption
                        key={country.code}
                        value={country.dialCode}
                        className={dropdownOptionClassName}
                    >
                        <span className="flex min-w-0 items-center gap-2">
                            <FlagIcon
                                src={countryFlagUrl(country.code)}
                                code={country.code}
                                title={country.name}
                            />
                            <span className="whitespace-nowrap font-medium tabular-nums">
                                {formatDialCode(country.dialCode)}
                            </span>
                            <span className="truncate text-gray-500 dark:text-gray-400">{country.name}</span>
                        </span>
                    </ListboxOption>
                ))}
            </ListboxOptions>
        </Listbox>
    );
}
