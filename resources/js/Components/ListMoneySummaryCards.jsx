/**
 * Totais monetários do conjunto filtrado (todas as páginas).
 * A UI fica no rodapé da DataTable — não use cards no topo da listagem.
 */
export function resolveVisibleMoneyTotals(valueSummary, columns = []) {
    if (!valueSummary?.count || !valueSummary.columns) {
        return null;
    }

    const moneyColumns = columns.filter((column) => column.money && valueSummary.columns[column.key]);

    if (moneyColumns.length === 0) {
        return null;
    }

    const totals = {};

    moneyColumns.forEach((column) => {
        totals[column.key] = Number(valueSummary.columns[column.key].value ?? 0);
    });

    return totals;
}
