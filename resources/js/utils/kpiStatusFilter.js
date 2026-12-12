function normalizeFilter(filter) {
    if (!filter) {
        return null;
    }

    if (typeof filter === 'string') {
        return { tql: filter, summary_card: null, sla_card: null };
    }

    return {
        tql: filter.tql || null,
        summary_card: filter.summary_card || null,
        sla_card: filter.sla_card || null,
    };
}

function escapeRegExp(value) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

export function removeTqlClause(tql, clause) {
    const current = (tql || '').trim();

    if (!current || !clause) {
        return current;
    }

    if (current === clause) {
        return '';
    }

    const escaped = escapeRegExp(clause);
    let next = current.replace(new RegExp(`\\s+AND\\s+${escaped}`, 'i'), '');
    next = next.replace(new RegExp(`${escaped}\\s+AND\\s+`, 'i'), '');

    return next.trim();
}

function tqlHasClause(tql, clause) {
    const current = (tql || '').trim();

    if (!current || !clause) {
        return false;
    }

    const escaped = escapeRegExp(clause);

    return new RegExp(`(?:^|\\sAND\\s)${escaped}(?:\\sAND\\s|$)`, 'i').test(current);
}

export function kpiFilterIsActive(filters, filter, kpis = []) {
    const selected = normalizeFilter(filter);

    if (!selected) {
        return false;
    }

    if (selected.summary_card) {
        return (filters?.summary_card ?? null) === selected.summary_card;
    }

    if (selected.sla_card) {
        return (filters?.sla_card ?? null) === selected.sla_card;
    }

    if (!selected.tql || !tqlHasClause(filters?.tql, selected.tql)) {
        return false;
    }

    const longest = kpis
        .map((item) => normalizeFilter(item.filter)?.tql)
        .filter((clause) => clause && tqlHasClause(filters?.tql, clause))
        .sort((left, right) => right.length - left.length)[0];

    return longest === selected.tql;
}

export function nextKpiQuery(filters, kpi, kpis = []) {
    const selected = normalizeFilter(kpi?.filter);
    const active = kpiFilterIsActive(filters, kpi?.filter, kpis);
    const clauses = kpis
        .map((item) => normalizeFilter(item.filter)?.tql)
        .filter(Boolean);

    let tql = filters?.tql || '';

    clauses
        .sort((left, right) => right.length - left.length)
        .forEach((clause) => {
            tql = removeTqlClause(tql, clause);
        });

    const next = {
        ...filters,
        tql,
        page: 1,
        summary_card: null,
        sla_card: null,
    };

    if (!active && selected) {
        if (selected.tql) {
            next.tql = next.tql ? `${next.tql} AND ${selected.tql}` : selected.tql;
        }

        if (selected.summary_card) {
            next.summary_card = selected.summary_card;
        }

        if (selected.sla_card) {
            next.sla_card = selected.sla_card;
        }
    }

    return next;
}
