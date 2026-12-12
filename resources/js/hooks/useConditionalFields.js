import { useCallback, useMemo } from 'react';

/**
 * Avalia regra visibleWhen contra dados do formulário.
 * visibleWhen: { field: value } | { field: [values] } | (data) => boolean
 */
export function evaluateVisibleWhen(visibleWhen, data) {
    if (visibleWhen == null) {
        return true;
    }

    if (typeof visibleWhen === 'function') {
        return visibleWhen(data);
    }

    return Object.entries(visibleWhen).every(([key, expected]) => {
        const actual = key.includes('.')
            ? key.split('.').reduce((obj, part) => obj?.[part], data)
            : data[key];

        if (Array.isArray(expected)) {
            return expected.includes(actual);
        }

        return actual === expected;
    });
}

/** Filtra abas com propriedade visibleWhen opcional. */
export function filterVisibleTabs(tabs, data) {
    return tabs.filter((tab) => evaluateVisibleWhen(tab.visibleWhen, data));
}

/**
 * Hook reutilizável para formulários multi-aba com campos condicionais (padrão GC).
 *
 * @param {{ data: object, tabs?: array, fields?: Record<string, { visibleWhen?: object|Function }> }} options
 */
export default function useConditionalFields({ data, tabs = [], fields = {} }) {
    const visibleTabs = useMemo(() => filterVisibleTabs(tabs, data), [tabs, data]);

    const isVisible = useCallback(
        (fieldKey) => {
            const field = fields[fieldKey];
            if (!field?.visibleWhen) {
                return true;
            }

            return evaluateVisibleWhen(field.visibleWhen, data);
        },
        [data, fields],
    );

    return {
        visibleTabs,
        isVisible,
        evaluateVisibleWhen: (rule) => evaluateVisibleWhen(rule, data),
    };
}

/** Regras GC comuns — parceiro PF/PJ/ES */
export const partnerTypeRules = {
    isPf: { type: 'pf' },
    isPj: { type: 'pj' },
    isForeign: { type: 'foreign' },
    isBrazilian: { type: ['pf', 'pj', 'simplified'] },
    showStateRegistration: (data) => data.type === 'pj' || (data.type === 'pf' && data.icms_taxpayer_type === 'contribuinte'),
};

/** Regras GC comuns — produto toggles */
export const productToggleRules = {
    showStockTab: (data) => !data.is_service && data.tracks_stock !== false,
    showFiscalProduct: (data) => !data.is_service && data.enable_nf !== false,
    showCompositionTab: (data) => !data.is_service && Boolean(data.has_composition),
    showVariants: (data) => !data.is_service && Boolean(data.has_variations),
};
