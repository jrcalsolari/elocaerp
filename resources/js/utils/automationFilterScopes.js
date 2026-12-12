/**
 * @param {Record<string, { label?: string, group?: string }>} flowConditionSchema
 * @returns {{ id: string, label: string, group: string }[]}
 */
export function scopeOptionsFromSchema(flowConditionSchema) {
    const entries = Object.entries(flowConditionSchema ?? {});

    return entries
        .map(([id, meta]) => ({
            id,
            label: meta?.label ?? id,
            group: meta?.group ?? 'Outros',
        }))
        .sort((a, b) => {
            const byGroup = a.group.localeCompare(b.group, 'pt-BR');
            if (byGroup !== 0) {
                return byGroup;
            }

            return a.label.localeCompare(b.label, 'pt-BR');
        });
}

export function scopeLabel(flowConditionSchema, scopeId) {
    const meta = flowConditionSchema?.[scopeId];

    return meta?.label ?? scopeId;
}