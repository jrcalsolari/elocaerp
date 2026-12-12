import { isBetweenOp, isEmptyOp, isMonthOp, isMultiOp } from './schema';

export const quoteValue = (value) => {
    const v = String(value ?? '').trim();
    if (v !== '' && !Number.isNaN(Number(v))) {
        return v;
    }

    return `"${v.replace(/"/g, '\\"')}"`;
};

export const rowToTql = (row) => {
    if (!row?.field || !row?.operator) {
        return null;
    }

    if (isEmptyOp(row.operator)) {
        return `${row.field} ${row.operator}`;
    }

    if (isMonthOp(row.operator)) {
        const month = Array.isArray(row.value) ? row.value[0] : row.value;
        if (month === undefined || month === null || String(month).trim() === '') {
            return null;
        }

        return `${row.field} IN MONTH (${quoteValue(month)})`;
    }

    if (isBetweenOp(row.operator)) {
        const from = row.value?.from ?? row.value?.[0];
        const to = row.value?.to ?? row.value?.[1];
        if (from === undefined || from === null || String(from).trim() === '') {
            return null;
        }
        if (to === undefined || to === null || String(to).trim() === '') {
            return null;
        }

        return `${row.field} BETWEEN (${quoteValue(from)}, ${quoteValue(to)})`;
    }

    if (isMultiOp(row.operator)) {
        const items = Array.isArray(row.value)
            ? row.value
            : String(row.value ?? '').split(',');
        const cleaned = items.map((v) => String(v).trim()).filter(Boolean);
        if (!cleaned.length) {
            return null;
        }

        return `${row.field} ${row.operator} (${cleaned.map(quoteValue).join(', ')})`;
    }

    const value = Array.isArray(row.value) ? row.value[0] : row.value;
    if (value === undefined || value === null || String(value).trim() === '') {
        return null;
    }

    return `${row.field} ${row.operator} ${quoteValue(value)}`;
};

export const rowsToTql = (rows) => (rows || []).map(rowToTql).filter(Boolean).join(' AND ');

const CLAUSE_SPLIT = /\s+AND\s+/i;

const parseQuotedValue = (raw) => {
    const trimmed = String(raw ?? '').trim();

    if (trimmed.startsWith('"') && trimmed.endsWith('"')) {
        return trimmed.slice(1, -1).replace(/\\"/g, '"');
    }

    return trimmed;
};

const splitCommaSeparated = (input) => {
    const parts = [];
    let current = '';
    let inQuotes = false;

    for (let index = 0; index < input.length; index += 1) {
        const char = input[index];

        if (char === '"' && input[index - 1] !== '\\') {
            inQuotes = ! inQuotes;
        }

        if (char === ',' && ! inQuotes) {
            parts.push(current.trim());
            current = '';

            continue;
        }

        current += char;
    }

    if (current.trim() !== '') {
        parts.push(current.trim());
    }

    return parts;
};

const parseClause = (clause) => {
    const trimmed = clause.trim();

    if (trimmed === '') {
        return null;
    }

    const emptyMatch = trimmed.match(/^([a-zA-Z0-9_]+)\s+(IS NOT EMPTY|IS EMPTY)$/i);

    if (emptyMatch) {
        return {
            field: emptyMatch[1],
            operator: emptyMatch[2].toUpperCase(),
            value: null,
        };
    }

    const inMonthMatch = trimmed.match(/^([a-zA-Z0-9_]+)\s+IN\s+MONTH\s+\((.+)\)$/i);

    if (inMonthMatch) {
        const month = parseQuotedValue(inMonthMatch[2].trim());

        return {
            field: inMonthMatch[1],
            operator: 'IN MONTH',
            value: month,
        };
    }

    const betweenMatch = trimmed.match(/^([a-zA-Z0-9_]+)\s+BETWEEN\s+\((.+)\)$/i);

    if (betweenMatch) {
        const [from, to] = splitCommaSeparated(betweenMatch[2]);

        return {
            field: betweenMatch[1],
            operator: 'BETWEEN',
            value: {
                from: parseQuotedValue(from),
                to: parseQuotedValue(to),
            },
        };
    }

    const multiMatch = trimmed.match(/^([a-zA-Z0-9_]+)\s+(NOT IN|IN)\s+\((.+)\)$/i);

    if (multiMatch) {
        return {
            field: multiMatch[1],
            operator: multiMatch[2].toUpperCase(),
            value: splitCommaSeparated(multiMatch[2]).map(parseQuotedValue),
        };
    }

    const simpleMatch = trimmed.match(/^([a-zA-Z0-9_]+)\s+(!=|!~|>=|<=|=|~|\^|\$|>|<)\s+(.+)$/);

    if (simpleMatch) {
        return {
            field: simpleMatch[1],
            operator: simpleMatch[2],
            value: parseQuotedValue(simpleMatch[3]),
        };
    }

    return null;
};

/**
 * Converte TQL salvo de volta para linhas do FilterRows.
 *
 * @return {Array<{field: string, operator: string, value: *}>}
 */
export const tqlToRows = (tql) => {
    const normalized = String(tql ?? '').trim();

    if (normalized === '') {
        return [];
    }

    return normalized
        .split(CLAUSE_SPLIT)
        .map(parseClause)
        .filter(Boolean);
};

export const rowsFromTql = (tql, schema = null) => {
    const rows = tqlToRows(tql);

    if (! schema?.conditionFields?.length) {
        return rows;
    }

    const allowed = new Set(schema.conditionFields.map((field) => field.key));

    return rows.filter((row) => allowed.has(row.field));
};
