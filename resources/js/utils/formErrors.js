/**
 * Resolve validation error for flat or dot-notation paths.
 * @param {Record<string, string>|undefined} errors
 * @param {string} path
 * @returns {string|undefined}
 */
/**
 * True when at least one validation error maps to a visible/highlightable field.
 * Avoids the orphan banner "Corrija os campos destacados" with nothing highlighted.
 * @param {Record<string, string>|undefined} errors
 * @param {string[]} highlightableRoots
 * @returns {boolean}
 */
export function hasHighlightableFormErrors(errors, highlightableRoots = []) {
    if (!errors || typeof errors !== 'object') {
        return false;
    }

    const keys = Object.keys(errors);

    if (keys.length === 0 || !Array.isArray(highlightableRoots) || highlightableRoots.length === 0) {
        return false;
    }

    const roots = new Set(highlightableRoots);

    return keys.some((key) => roots.has(String(key).split('.')[0]));
}

export function getFieldError(errors, path) {
    if (!errors || !path) {
        return undefined;
    }

    if (errors[path]) {
        return errors[path];
    }

    const normalized = path.replace(/\[(\d+)\]/g, '.$1');
    return errors[normalized];
}

/**
 * Find first tab id that contains a field with validation error.
 * @param {Record<string, string>} errors
 * @param {Record<string, string[]>} tabFieldMap
 * @returns {string|null}
 */
export function firstErrorTab(errors, tabFieldMap) {
    if (!errors || !tabFieldMap) {
        return null;
    }

    const errorKeys = Object.keys(errors);

    for (const [tabId, fields] of Object.entries(tabFieldMap)) {
        const hasError = fields.some((field) =>
            errorKeys.some((key) => key === field || key.startsWith(`${field}.`)),
        );
        if (hasError) {
            return tabId;
        }
    }

    return null;
}

/**
 * Scroll to first element with data-field-error attribute.
 */
export function scrollToFirstError() {
    const el = document.querySelector('[data-field-error="true"]');
    el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

/**
 * Strip non-digits from string.
 */
export function digitsOnly(value) {
    return String(value ?? '').replace(/\D/g, '');
}

/**
 * Apply simple mask pattern (# = digit).
 */
export function applyMask(value, pattern) {
    const digits = digitsOnly(value);
    let result = '';
    let digitIndex = 0;

    for (let i = 0; i < pattern.length && digitIndex < digits.length; i += 1) {
        if (pattern[i] === '#') {
            result += digits[digitIndex];
            digitIndex += 1;
        } else {
            result += pattern[i];
        }
    }

    return result;
}

export const MASKS = {
    cpf: '###.###.###-##',
    cnpj: '##.###.###/####-##',
    cep: '#####-###',
    /** Máscara dinâmica — use com MaskedInput (fixo 10 díg. / celular 11 díg.) */
    phone: '__dynamic_phone__',
};

const PHONE_MASK_LANDLINE = '(##) ####-####';
const PHONE_MASK_MOBILE = '(##) #####-####';

export function phoneMaskPattern(value) {
    const digits = digitsOnly(value);
    return digits.length > 10 ? PHONE_MASK_MOBILE : PHONE_MASK_LANDLINE;
}

export function applyPhoneMask(value) {
    const digits = digitsOnly(value).slice(0, 11);
    return applyMask(digits, phoneMaskPattern(digits));
}

export function isPhoneMask(mask) {
    return mask === MASKS.phone;
}

export function formatCurrencyDisplay(value) {
    if (value === '' || value === null || value === undefined) {
        return '';
    }
    const num = Number(value);
    if (Number.isNaN(num)) {
        return '';
    }
    return num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function parseCurrencyInput(value) {
    const str = String(value ?? '').trim();

    if (str === '') {
        return '';
    }

    // Valor já normalizado pelo estado (ex.: "350.00")
    if (/^-?\d+\.\d{1,2}$/.test(str)) {
        return parseFloat(str).toFixed(2);
    }

    const cleaned = str.replace(/[^\d,.-]/g, '');

    if (cleaned.includes(',')) {
        const normalized = cleaned.replace(/\./g, '').replace(',', '.');
        const num = parseFloat(normalized);

        return Number.isNaN(num) ? '' : num.toFixed(2);
    }

    const num = parseFloat(cleaned);

    return Number.isNaN(num) ? '' : num.toFixed(2);
}

function isRepeatedDigits(digits) {
    return digits.length > 0 && /^(\d)\1+$/.test(digits);
}

function isValidCpf(digits) {
    if (digits.length !== 11 || isRepeatedDigits(digits)) {
        return false;
    }

    for (let t = 9; t < 11; t += 1) {
        let sum = 0;
        for (let i = 0; i < t; i += 1) {
            sum += Number(digits[i]) * ((t + 1) - i);
        }
        const digit = ((10 * sum) % 11) % 10;
        if (Number(digits[t]) !== digit) {
            return false;
        }
    }

    return true;
}

function isValidCnpj(digits) {
    if (digits.length !== 14 || isRepeatedDigits(digits)) {
        return false;
    }

    const weightsFirst = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    const weightsSecond = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    const checkDigit = (weights) => {
        const sum = weights.reduce((total, weight, index) => total + Number(digits[index]) * weight, 0);
        const remainder = sum % 11;
        return remainder < 2 ? 0 : 11 - remainder;
    };

    return Number(digits[12]) === checkDigit(weightsFirst) && Number(digits[13]) === checkDigit(weightsSecond);
}

export function isValidBrazilianDocument(value, personType = null) {
    const digits = digitsOnly(value);
    if (!digits) {
        return false;
    }

    if (personType === 'pf') {
        return isValidCpf(digits);
    }

    if (personType === 'pj') {
        return isValidCnpj(digits);
    }

    return digits.length === 11 ? isValidCpf(digits) : digits.length === 14 && isValidCnpj(digits);
}

export function formatDocument(value, type) {
    const digits = digitsOnly(value);
    if (type === 'pf') {
        return applyMask(digits.slice(0, 11), MASKS.cpf);
    }
    if (type === 'pj') {
        return applyMask(digits.slice(0, 14), MASKS.cnpj);
    }
    return value;
}

export function formatPhone(value) {
    return applyPhoneMask(value);
}

export function formatCep(value) {
    return applyMask(digitsOnly(value).slice(0, 8), MASKS.cep);
}
