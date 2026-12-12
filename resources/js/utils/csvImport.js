const IGNORE = '';

function normalizeKey(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim()
        .replace(/[\s-]+/g, '_');
}

export function detectCsvDelimiter(firstLine) {
    const semicolons = (firstLine.match(/;/g) ?? []).length;
    const commas = (firstLine.match(/,/g) ?? []).length;

    return semicolons > commas ? ';' : ',';
}

export function parseCsvLine(line, delimiter = ',') {
    const result = [];
    let current = '';
    let inQuotes = false;

    for (let index = 0; index < line.length; index += 1) {
        const char = line[index];

        if (char === '"') {
            if (inQuotes && line[index + 1] === '"') {
                current += '"';
                index += 1;
            } else {
                inQuotes = ! inQuotes;
            }
        } else if (char === delimiter && ! inQuotes) {
            result.push(current.trim());
            current = '';
        } else {
            current += char;
        }
    }

    result.push(current.trim());

    return result;
}

/**
 * @param {File} file
 * @param {number} previewRows
 * @returns {Promise<{ header: string[], rows: string[][], delimiter: string, totalRows: number }>}
 */
export async function parseCsvFilePreview(file, previewRows = 5) {
    const text = await file.text();
    const lines = text.split(/\r?\n/).filter((line) => line.trim() !== '');

    if (lines.length === 0) {
        return { header: [], rows: [], delimiter: ',', totalRows: 0 };
    }

    const delimiter = detectCsvDelimiter(lines[0]);
    const header = parseCsvLine(lines[0], delimiter);
    const rows = lines
        .slice(1, 1 + previewRows)
        .map((line) => parseCsvLine(line, delimiter));

    return {
        header,
        rows,
        delimiter,
        totalRows: Math.max(lines.length - 1, 0),
    };
}

/**
 * @param {File} file
 * @returns {Promise<{ header: string[], rows: string[][], delimiter: string, totalRows: number }>}
 */
export async function parseCsvFileFull(file) {
    const text = await file.text();
    const lines = text.split(/\r?\n/).filter((line) => line.trim() !== '');

    if (lines.length === 0) {
        return { header: [], rows: [], delimiter: ',', totalRows: 0 };
    }

    const delimiter = detectCsvDelimiter(lines[0]);
    const header = parseCsvLine(lines[0], delimiter);
    const rows = lines.slice(1).map((line) => parseCsvLine(line, delimiter));

    return {
        header,
        rows,
        delimiter,
        totalRows: rows.length,
    };
}

/**
 * @param {Array<{ key: string, aliases?: string[] }>} schemaFields
 * @param {string[]} sourceColumns
 * @returns {Record<string, string>}
 */
export function suggestColumnMap(schemaFields, sourceColumns) {
    const normalizedSources = sourceColumns.map((column) => ({
        original: column,
        normalized: normalizeKey(column),
    }));

    const used = new Set();
    const map = {};

    schemaFields.forEach((field) => {
        const candidates = [field.key, ...(field.aliases ?? [])].map(normalizeKey);

        const match = normalizedSources.find(
            (source) => ! used.has(source.original) && candidates.includes(source.normalized),
        );

        map[field.key] = match?.original ?? IGNORE;
        if (match) {
            used.add(match.original);
        }
    });

    return map;
}

export function isColumnMapValid(schemaFields, columnMap) {
    return schemaFields
        .filter((field) => field.required)
        .every((field) => Boolean(columnMap[field.key]));
}

export { IGNORE as IGNORE_COLUMN };
