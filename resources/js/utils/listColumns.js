export function defaultVisibleColumnKeys(columns) {
    if (! columns?.length) {
        return [];
    }

    const withDefaultTrue = columns.filter((col) => col.default === true).map((col) => col.key);
    if (withDefaultTrue.length > 0) {
        return withDefaultTrue;
    }

    return columns.filter((col) => col.defaultVisible !== false).map((col) => col.key);
}

/** Colunas visíveis iniciais no hub de relatórios (mesma regra: `default: true` do backend). */
export function reportDefaultVisibleColumnKeys(columns) {
    return defaultVisibleColumnKeys(columns);
}

/**
 * Colunas dinâmicas de campos extras (cf_*) a partir de fieldLabels do TQL.
 */
export function buildCustomFieldColumns(fieldLabels = {}) {
    return Object.entries(fieldLabels)
        .filter(([key]) => key.startsWith('cf_'))
        .map(([key, label]) => ({
            key,
            label,
            defaultVisible: false,
            render: (row) => {
                const fieldKey = key.slice(3);
                const value = row.custom_fields?.[fieldKey];
                if (value === null || value === undefined || value === '') {
                    return '—';
                }
                return String(value);
            },
        }));
}

function columnKeys(columns) {
    if (! Array.isArray(columns)) {
        return [];
    }

    return columns.map((col) => col.key);
}

function migrateLegacyColumnStorage(visibleArray, columns, defaultOrder, defaultVisible) {
    const available = new Set(columnKeys(columns));
    const visible = visibleArray.filter((key) => available.has(key));
    const validVisible = visible.length > 0 ? visible : defaultVisible.filter((key) => available.has(key));
    const hidden = defaultOrder.filter((key) => ! validVisible.includes(key));

    return {
        order: [...validVisible, ...hidden],
        visible: validVisible,
    };
}

function normalizeColumnPreferences(prefs, columns, defaultOrder, defaultVisible) {
    const available = new Set(columnKeys(columns));
    const order = [];
    const seen = new Set();

    prefs.order.forEach((key) => {
        if (available.has(key) && ! seen.has(key)) {
            order.push(key);
            seen.add(key);
        }
    });

    defaultOrder.forEach((key, index) => {
        if (seen.has(key)) {
            return;
        }

        const previous = defaultOrder.slice(0, index).reverse().find((candidate) => seen.has(candidate));

        if (! previous) {
            order.unshift(key);
        } else {
            order.splice(order.indexOf(previous) + 1, 0, key);
        }

        seen.add(key);
    });

    const visible = prefs.visible.filter((key) => available.has(key));
    const savedOrder = new Set(prefs.order.filter((key) => available.has(key)));
    const addedDefaults = defaultVisible.filter(
        (key) => available.has(key) && ! savedOrder.has(key) && ! visible.includes(key),
    );
    const validVisible = visible.length > 0
        ? [...visible, ...addedDefaults]
        : defaultVisible.filter((key) => available.has(key));

    return { order, visible: validVisible };
}

export function loadColumnPreferences(storageKey, columns, defaultVisibleKeys) {
    const defaultOrder = columnKeys(columns);
    const defaultVisible = defaultVisibleKeys ?? defaultVisibleColumnKeys(columns);

    if (! storageKey || typeof window === 'undefined') {
        return { order: defaultOrder, visible: defaultVisible };
    }

    try {
        const raw = localStorage.getItem(storageKey);

        if (! raw) {
            return { order: defaultOrder, visible: defaultVisible };
        }

        const parsed = JSON.parse(raw);

        if (Array.isArray(parsed)) {
            return migrateLegacyColumnStorage(parsed, columns, defaultOrder, defaultVisible);
        }

        if (parsed && typeof parsed === 'object' && Array.isArray(parsed.order) && Array.isArray(parsed.visible)) {
            return normalizeColumnPreferences(parsed, columns, defaultOrder, defaultVisible);
        }

        return { order: defaultOrder, visible: defaultVisible };
    } catch {
        return { order: defaultOrder, visible: defaultVisible };
    }
}

export function saveColumnPreferences(storageKey, prefs) {
    if (! storageKey || typeof window === 'undefined') {
        return;
    }

    localStorage.setItem(storageKey, JSON.stringify(prefs));
}

export function orderedVisibleKeys(prefs) {
    const visibleSet = new Set(prefs.visible);

    return prefs.order.filter((key) => visibleSet.has(key));
}

export function loadVisibleColumnKeys(storageKey, columns, defaultKeys) {
    return orderedVisibleKeys(loadColumnPreferences(storageKey, columns, defaultKeys));
}

export function reconcileColumnPreferences(prefs, columns, previousOrderKeys, defaultVisibleKeys) {
    const available = new Set(columnKeys(columns));
    const previousSet = new Set(previousOrderKeys);
    const defaults = defaultVisibleKeys ?? defaultVisibleColumnKeys(columns);

    const order = prefs.order.filter((key) => available.has(key));
    const visible = prefs.visible.filter((key) => available.has(key));

    columns.forEach((column) => {
        if (! order.includes(column.key)) {
            order.push(column.key);
        }
    });

    const added = columnKeys(columns).filter((key) => ! previousSet.has(key));
    const keptVisible = visible.filter((key) => order.includes(key));
    const newVisible = defaults.filter((key) => added.includes(key) && ! keptVisible.includes(key));
    const mergedVisible = [...keptVisible, ...newVisible];

    return {
        order,
        visible: mergedVisible.length > 0 ? mergedVisible : defaults.filter((key) => available.has(key)),
    };
}

/**
 * Monta colunas visíveis a partir de definição + keys selecionadas.
 */
export function filterColumnsByKeys(columns, visibleKeys) {
    if (! visibleKeys?.length) {
        return columns;
    }

    return columns.filter((col) => visibleKeys.includes(col.key));
}

const autoHideEmptyKeys = new Set(['salesperson', 'sales_channel']);

export function columnHidesWhenEmpty(column) {
    return column?.hideWhenEmpty === true || autoHideEmptyKeys.has(column?.key);
}

export function salespersonListName(row) {
    return row?.salesperson?.name
        || row?.parties?.find((party) => party.role === 'salesperson')?.partner?.name
        || null;
}

export function salesChannelListName(row) {
    return row?.sales_channel?.name || row?.salesChannel?.name || null;
}

export function columnHasListValue(row, column) {
    if (typeof column?.hasValue === 'function') {
        return Boolean(column.hasValue(row));
    }

    if (column?.key === 'salesperson') {
        return Boolean(salespersonListName(row));
    }

    if (column?.key === 'sales_channel') {
        return Boolean(salesChannelListName(row));
    }

    const value = row?.[column?.key];

    if (value && typeof value === 'object') {
        return Boolean(value.name || value.id);
    }

    return value != null && String(value).trim() !== '' && value !== '—';
}

/**
 * Coluna opcional: some da tabela/picker quando 100% das linhas da página estão vazias.
 */
export function hideEmptyColumns(columns, rows = []) {
    if (! Array.isArray(columns) || columns.length === 0) {
        return columns ?? [];
    }

    const listRows = Array.isArray(rows) ? rows : [];

    return columns.filter((column) => {
        if (! columnHidesWhenEmpty(column)) {
            return true;
        }

        return listRows.some((row) => columnHasListValue(row, column));
    });
}

/**
 * Enriquece definições estáticas com renderers opcionais passados pelo Index.
 */
export function buildColumnsFromConfig(configColumns, renderers = {}) {
    return configColumns.map((col) => ({
        ...col,
        render: renderers[col.key] ?? col.render,
    }));
}
