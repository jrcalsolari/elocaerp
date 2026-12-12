/** @typedef {{ code: string, name: string, dialCode: string }} WhatsAppCountry */

/** @type {WhatsAppCountry[]} */
const COUNTRIES = [
    { code: 'BR', name: 'Brasil', dialCode: '55' },
    { code: 'US', name: 'Estados Unidos', dialCode: '1' },
    { code: 'PT', name: 'Portugal', dialCode: '351' },
    { code: 'AR', name: 'Argentina', dialCode: '54' },
    { code: 'BO', name: 'Bolívia', dialCode: '591' },
    { code: 'CL', name: 'Chile', dialCode: '56' },
    { code: 'CO', name: 'Colômbia', dialCode: '57' },
    { code: 'PY', name: 'Paraguai', dialCode: '595' },
    { code: 'PE', name: 'Peru', dialCode: '51' },
    { code: 'UY', name: 'Uruguai', dialCode: '598' },
    { code: 'VE', name: 'Venezuela', dialCode: '58' },
    { code: 'MX', name: 'México', dialCode: '52' },
    { code: 'ES', name: 'Espanha', dialCode: '34' },
    { code: 'DE', name: 'Alemanha', dialCode: '49' },
    { code: 'FR', name: 'França', dialCode: '33' },
    { code: 'GB', name: 'Reino Unido', dialCode: '44' },
    { code: 'IT', name: 'Itália', dialCode: '39' },
    { code: 'CN', name: 'China', dialCode: '86' },
    { code: 'JP', name: 'Japão', dialCode: '81' },
];

export const DEFAULT_WHATSAPP_COUNTRY_CODE = '55';

/** Brasil primeiro; demais países em ordem alfabética. */
export const WHATSAPP_COUNTRIES = [
    COUNTRIES[0],
    ...COUNTRIES.slice(1).sort((a, b) => a.name.localeCompare(b.name, 'pt-BR')),
];

export function findWhatsAppCountryByDialCode(dialCode) {
    return WHATSAPP_COUNTRIES.find((country) => country.dialCode === String(dialCode ?? ''));
}
