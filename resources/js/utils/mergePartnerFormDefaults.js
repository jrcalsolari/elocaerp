/**
 * @param {Record<string, unknown>} base
 * @param {{ initialType?: string, byAudience?: Record<string, Record<string, unknown>> } | null | undefined} formDefaults
 * @param {string} [partnerType]
 */
export function mergePartnerFormDefaults(base, formDefaults, partnerType) {
    if (!formDefaults?.byAudience) {
        return base;
    }

    const type = partnerType ?? formDefaults.initialType ?? base.type ?? 'pj';
    const audienceDefaults = formDefaults.byAudience[type] ?? {};

    const merged = { ...base };

    if (formDefaults.initialType) {
        merged.type = formDefaults.initialType;
    }

    for (const [key, value] of Object.entries(audienceDefaults)) {
        if (key === 'type') {
            continue;
        }
        merged[key] = value;
    }

    if (merged.type === undefined || merged.type === null || merged.type === '') {
        merged.type = type;
    }

    return merged;
}

/**
 * @param {Record<string, unknown>} data
 * @param {string} oldType
 * @param {string} newType
 * @param {{ byAudience?: Record<string, Record<string, unknown>> } | null | undefined} formDefaults
 * @param {string[]} defaultFieldKeys
 */
export function reapplyPartnerDefaultsOnTypeChange(data, oldType, newType, formDefaults, defaultFieldKeys) {
    if (!formDefaults?.byAudience || oldType === newType) {
        return data;
    }

    const oldDefaults = formDefaults.byAudience[oldType] ?? {};
    const newDefaults = formDefaults.byAudience[newType] ?? {};
    const next = { ...data, type: newType };

    for (const key of defaultFieldKeys) {
        if (key === 'type') {
            continue;
        }

        const current = data[key];
        const oldDefault = oldDefaults[key];

        const unchanged = valuesEqualForDefault(current, oldDefault, key);
        if (unchanged && Object.prototype.hasOwnProperty.call(newDefaults, key)) {
            next[key] = newDefaults[key];
        }
    }

    return next;
}

function valuesEqualForDefault(current, oldDefault, key) {
    if (!Object.prototype.hasOwnProperty.call({ [key]: oldDefault }, key) && oldDefault === undefined) {
        return current === '' || current === null || current === false;
    }

    if (typeof oldDefault === 'boolean') {
        return current === oldDefault;
    }

    if (oldDefault === null || oldDefault === undefined || oldDefault === '') {
        return current === '' || current === null || current === undefined;
    }

    return String(current ?? '') === String(oldDefault);
}
