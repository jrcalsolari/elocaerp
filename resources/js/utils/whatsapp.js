import { digitsOnly } from '@/utils/formErrors';

export function buildWhatsAppUrl(countryCode, phone) {
    const localDigits = digitsOnly(phone);
    const dialCode = digitsOnly(countryCode);

    if (!localDigits || !dialCode) {
        return null;
    }

    return `https://wa.me/${dialCode}${localDigits}`;
}

export function hasWhatsAppNumber(countryCode, phone, minDigits = 10) {
    return digitsOnly(phone).length >= minDigits && digitsOnly(countryCode).length > 0;
}
