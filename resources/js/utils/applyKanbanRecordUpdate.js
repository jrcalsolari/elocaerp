import { recordTitle } from '@/Components/Kanban/kanbanCardMeta';

/**
 * Extrai filtro de status simples do TQL (ex.: status = "open").
 *
 * @returns {string|null}
 */
export function parseTqlStatusFilter(tql) {
    if (!tql || typeof tql !== 'string') {
        return null;
    }

    const match = tql.match(/status\s*=\s*["']([^"']+)["']/i);

    return match?.[1] ?? null;
}

/**
 * Verifica se o registro passa nos filtros client-side (status TQL + busca).
 */
export function passesKanbanFilters({ row, tql, search }) {
    const statusFilter = parseTqlStatusFilter(tql);

    if (statusFilter && row?.status !== statusFilter) {
        return false;
    }

    const term = (search ?? '').trim().toLowerCase();

    if (!term) {
        return true;
    }

    const haystack = [
        row?.number,
        row?.description,
        row?.subject,
        row?.notes,
        row?.document?.number,
        row?.partner?.name,
    ]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();

    return haystack.includes(term);
}

function deepMergeRow(existing, patch) {
    if (!existing) {
        return patch;
    }

    const next = { ...existing, ...patch };

    if (patch?.ticket_details) {
        next.ticket_details = {
            ...(existing.ticket_details ?? {}),
            ...patch.ticket_details,
        };
    }

    if (patch?.parties) {
        next.parties = patch.parties;
    }

    if (patch?.partner) {
        next.partner = patch.partner;
    }

    return next;
}

function amountDelta(row, amountKey, sign) {
    if (!amountKey) {
        return 0;
    }

    const value = Number(row?.[amountKey] ?? 0);

    if (Number.isNaN(value)) {
        return 0;
    }

    return sign * value;
}

function adjustColumnTotals(column, { amountKey, deltaCount, row, removedRow }) {
    const next = { ...column, sums: { ...(column.sums ?? {}) } };
    next.count = Math.max(0, (next.count ?? 0) + deltaCount);

    if (amountKey) {
        const current = Number(next.sums[amountKey] ?? 0);
        const delta = removedRow
            ? amountDelta(removedRow, amountKey, -1)
            : amountDelta(row, amountKey, 1);

        next.sums[amountKey] = current + delta;
    }

    const itemCount = next.items?.length ?? 0;
    next.has_more = next.count > itemCount;

    return next;
}

function findCardLocation(columns, id) {
    const targetId = String(id);

    for (let columnIndex = 0; columnIndex < columns.length; columnIndex += 1) {
        const items = columns[columnIndex].items ?? [];
        const cardIndex = items.findIndex((row) => String(row.id) === targetId);

        if (cardIndex >= 0) {
            return { columnIndex, cardIndex, column: columns[columnIndex], row: items[cardIndex] };
        }
    }

    return null;
}

function removeFromColumn(column, cardIndex, amountKey) {
    const items = [...(column.items ?? [])];
    const [removed] = items.splice(cardIndex, 1);

    return {
        column: adjustColumnTotals({ ...column, items }, {
            amountKey,
            deltaCount: -1,
            removedRow: removed,
        }),
        removed,
    };
}

function insertAtTop(column, row, amountKey) {
    const items = [row, ...(column.items ?? [])];

    return adjustColumnTotals({ ...column, items }, {
        amountKey,
        deltaCount: 1,
        row,
    });
}

/**
 * Aplica evento realtime no estado local das colunas do Kanban.
 *
 * @returns {{ columns: array, flashId: string|null }}
 */
export function applyKanbanRecordUpdate({ columns, payload, amountKey, tql, search }) {
    if (!payload?.id || !Array.isArray(columns)) {
        return { columns, flashId: null };
    }

    const id = String(payload.id);
    let nextColumns = columns.map((column) => ({ ...column, items: [...(column.items ?? [])], sums: { ...(column.sums ?? {}) } }));
    let flashId = null;

    if (payload.removed) {
        const location = findCardLocation(nextColumns, id);

        if (!location) {
            return { columns, flashId: null };
        }

        const { column } = removeFromColumn(location.column, location.cardIndex, amountKey);
        nextColumns[location.columnIndex] = column;

        return { columns: nextColumns, flashId: null };
    }

    const location = findCardLocation(nextColumns, id);
    const status = payload.status;
    const targetColumnIndex = nextColumns.findIndex((column) => column.key === status);

    if (payload.created) {
        if (location || !payload.card) {
            return { columns, flashId: null };
        }

        const row = payload.card;

        if (!passesKanbanFilters({ row, tql, search })) {
            return { columns, flashId: null };
        }

        if (targetColumnIndex < 0) {
            return { columns, flashId: null };
        }

        nextColumns[targetColumnIndex] = insertAtTop(nextColumns[targetColumnIndex], row, amountKey);
        flashId = id;

        return { columns: nextColumns, flashId };
    }

    if (!location) {
        return { columns, flashId: null };
    }

    const mergedRow = deepMergeRow(location.row, payload.patch ?? {});

    if (!passesKanbanFilters({ row: mergedRow, tql, search })) {
        const { column } = removeFromColumn(location.column, location.cardIndex, amountKey);
        nextColumns[location.columnIndex] = column;

        return { columns: nextColumns, flashId: null };
    }

    if (targetColumnIndex < 0) {
        const { column } = removeFromColumn(location.column, location.cardIndex, amountKey);
        nextColumns[location.columnIndex] = column;

        return { columns: nextColumns, flashId: null };
    }

    const previousStatus = payload.previous_status ?? location.column.key;

    if (previousStatus === status || location.column.key === status) {
        const items = [...(location.column.items ?? [])];
        items[location.cardIndex] = mergedRow;
        nextColumns[location.columnIndex] = { ...location.column, items };
        flashId = id;

        return { columns: nextColumns, flashId };
    }

    const { column: sourceWithoutCard, removed } = removeFromColumn(location.column, location.cardIndex, amountKey);
    nextColumns[location.columnIndex] = sourceWithoutCard;

    const movedRow = deepMergeRow(removed, payload.patch ?? {});
    nextColumns[targetColumnIndex] = insertAtTop(nextColumns[targetColumnIndex], movedRow, amountKey);
    flashId = id;

    return { columns: nextColumns, flashId };
}

/**
 * Texto de busca para validar create (exportado para testes manuais).
 */
export function rowSearchText(row) {
    return recordTitle(row);
}
