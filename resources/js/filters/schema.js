export const fieldType = (fieldKey, schema) =>
    schema?.conditionFields?.find((f) => f.key === fieldKey)?.type || 'text';

export const operatorsFor = (fieldKey, schema) => schema?.operators?.[fieldKey] || ['='];

export const isEmptyOp = (op) => op === 'IS EMPTY' || op === 'IS NOT EMPTY';

export const isMultiOp = (op) => op === 'IN' || op === 'NOT IN';

export const isBetweenOp = (op) => op === 'BETWEEN';

export const isMonthOp = (op) => op === 'IN MONTH';

const EMPTY_LABELS = {
    'IS EMPTY': 'é nulo ou vazio',
    'IS NOT EMPTY': 'não é nulo ou vazio',
};

const COMPARISON_LABELS = {
    '=': 'igual a',
    '!=': 'diferente de',
    IN: 'está em',
    'NOT IN': 'não está em',
    BETWEEN: 'está entre',
    'IN MONTH': 'no mês de',
    '>': 'depois de',
    '<': 'antes de',
    '>=': 'em ou depois de',
    '<=': 'em ou antes de',
};

const TEXT_LABELS = {
    ...COMPARISON_LABELS,
    ...EMPTY_LABELS,
    '~': 'contém',
    '!~': 'não contém',
    '^': 'começa com',
    $: 'termina com',
};

const EQUALITY_TYPES = new Set(['select', 'bool', 'number', 'date', 'relation']);

export const operatorLabel = (op, fieldTypeName = 'text') => {
    if (isEmptyOp(op)) {
        return EMPTY_LABELS[op] || op;
    }

    if (fieldTypeName === 'text') {
        return TEXT_LABELS[op] || op;
    }

    if (EQUALITY_TYPES.has(fieldTypeName)) {
        return COMPARISON_LABELS[op] || op;
    }

    return TEXT_LABELS[op] || op;
};

export const defaultValueForOperator = (op) => {
    if (isEmptyOp(op)) {
        return null;
    }
    if (isMultiOp(op)) {
        return [];
    }
    if (isBetweenOp(op)) {
        return { from: '', to: '' };
    }
    if (isMonthOp(op)) {
        return String(new Date().getMonth() + 1);
    }

    return '';
};
