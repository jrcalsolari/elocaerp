/**
 * Helpers para o resumo exibido no cabeçalho de seções recolhidas (FormDetailSection).
 */

function isFilled(value) {
    if (value === null || value === undefined) {
        return false;
    }

    if (typeof value === 'string') {
        return value.trim() !== '';
    }

    if (Array.isArray(value)) {
        return value.length > 0;
    }

    return true;
}

/**
 * Label da opção cujo id/valor bate com `value` (comparação por string).
 * @param {Array<Record<string, any>>} options
 * @param {string|number|null|undefined} value
 * @param {{ valueKey?: string, labelKey?: string }} [config]
 * @returns {string|null}
 */
export function optionLabel(options, value, { valueKey = 'id', labelKey = 'name' } = {}) {
    if (!isFilled(value) || !Array.isArray(options)) {
        return null;
    }

    const match = options.find((option) => String(option?.[valueKey] ?? option?.id) === String(value));

    if (!match) {
        return null;
    }

    return match.label ?? match[labelKey] ?? match.name ?? null;
}

/**
 * Monta "Label: valor · Label: valor" ignorando vazios.
 * Aceita string solta (sem label) para valores autoexplicativos (ex.: "À vista").
 * @param {Array<{label?: string, value: any}|string|null|false|undefined>} pairs
 * @returns {string}
 */
export function summarizeFields(pairs) {
    return (pairs ?? [])
        .map((pair) => {
            if (!pair) {
                return null;
            }

            if (typeof pair === 'string') {
                return isFilled(pair) ? pair : null;
            }

            if (!isFilled(pair.value)) {
                return null;
            }

            const value = pair.value === true ? 'Sim' : String(pair.value);

            return pair.label ? `${pair.label}: ${value}` : value;
        })
        .filter(Boolean)
        .join(' · ');
}

/**
 * True se algum erro de validação pertence a um dos campos (inclui caminhos aninhados "items.0.x").
 * @param {Record<string, string>|undefined} errors
 * @param {string[]} fields
 * @returns {boolean}
 */
export function hasErrorsIn(errors, fields) {
    if (!errors || !Array.isArray(fields) || fields.length === 0) {
        return false;
    }

    const keys = Object.keys(errors);

    return fields.some((field) => keys.some((key) => key === field || key.startsWith(`${field}.`)));
}
