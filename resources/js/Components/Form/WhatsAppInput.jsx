import MaskedInput from '@/Components/Form/MaskedInput';
import WhatsAppDdiSelect from '@/Components/Form/WhatsAppDdiSelect';
import { DEFAULT_WHATSAPP_COUNTRY_CODE } from '@/config/whatsappCountries';
import { MASKS } from '@/utils/formErrors';
import { buildWhatsAppUrl, hasWhatsAppNumber } from '@/utils/whatsapp';

export default function WhatsAppInput({
    id,
    phone = '',
    countryCode = DEFAULT_WHATSAPP_COUNTRY_CODE,
    onPhoneChange,
    onCountryChange,
    hasError = false,
    className = '',
}) {
    const canOpen = hasWhatsAppNumber(countryCode, phone);
    const whatsAppUrl = canOpen ? buildWhatsAppUrl(countryCode, phone) : null;

    return (
        <div className={`grid grid-cols-[6.25rem_minmax(0,1fr)] items-center gap-1.5 ${className}`}>
            <WhatsAppDdiSelect
                value={countryCode || DEFAULT_WHATSAPP_COUNTRY_CODE}
                onChange={(next) => onCountryChange?.(next)}
                hasError={hasError}
            />

            <div className="relative min-w-0">
                <MaskedInput
                    id={id}
                    mask={MASKS.phone}
                    className={`block w-full ${canOpen ? '!pr-9' : ''}`}
                    value={phone}
                    onChange={(event) => onPhoneChange?.(event.target.value)}
                    hasError={hasError}
                />

                {canOpen && whatsAppUrl && (
                    <a
                        href={whatsAppUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        title="Abrir conversa no WhatsApp"
                        aria-label="Abrir conversa no WhatsApp"
                        className="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-green-600 transition-colors hover:text-green-700 dark:text-green-400 dark:hover:text-green-300"
                    >
                        <i className="fa-brands fa-whatsapp text-lg" aria-hidden />
                    </a>
                )}
            </div>
        </div>
    );
}
