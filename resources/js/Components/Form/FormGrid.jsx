const GRID_CLASS = 'grid w-full grid-cols-12 gap-x-4 gap-y-4';

/** Mobile: col-span-12. A partir de md: proporção exata na linha (soma dos spans = 12). */
const SPAN_CLASSES = {
    1: 'col-span-12 md:col-span-1',
    2: 'col-span-12 md:col-span-2',
    3: 'col-span-12 md:col-span-3',
    4: 'col-span-12 md:col-span-4',
    5: 'col-span-12 md:col-span-5',
    6: 'col-span-12 md:col-span-6',
    7: 'col-span-12 md:col-span-7',
    8: 'col-span-12 md:col-span-8',
    9: 'col-span-12 md:col-span-9',
    10: 'col-span-12 md:col-span-10',
    11: 'col-span-12 md:col-span-11',
    12: 'col-span-12',
};

export function fieldSpanClass(span = 6) {
    return SPAN_CLASSES[span] ?? SPAN_CLASSES[6];
}

export default function FormGrid({ className = '', children }) {
    return <div className={`${GRID_CLASS} ${className}`.trim()}>{children}</div>;
}

/** @deprecated Mantido para Settings inline CRUD */
export function inlineCrudGridClass(fieldCount) {
    if (fieldCount <= 2) {
        return 'sm:grid-cols-2 lg:grid-cols-3';
    }
    if (fieldCount <= 3) {
        return 'sm:grid-cols-2 lg:grid-cols-4';
    }
    return 'sm:grid-cols-2 lg:grid-cols-5';
}

/** @deprecated Use fieldSpanClass(span) */
export const FIELD_SPAN = {
    xs: fieldSpanClass(2),
    sm: fieldSpanClass(3),
    md: fieldSpanClass(4),
    lg: fieldSpanClass(6),
    full: fieldSpanClass(12),
};
