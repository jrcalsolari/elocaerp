/** Ações já expostas no pedido (DANFE/XML no hero ou rotas da venda). */
export const SALE_FISCAL_DUPLICATE_MENU_KEYS = new Set(['danfe', 'print', 'xml']);

/**
 * @param {Array<{ key: string }>} items
 */
export function withoutSaleDuplicateFiscalActions(items) {
    return items.filter((item) => !SALE_FISCAL_DUPLICATE_MENU_KEYS.has(item.key));
}

/**
 * @param {object} row — linha da listagem de vendas
 * @param {import('@/hooks/useFiscalDocumentActions').buildMenuItems} buildMenuItems
 */
export function saleFiscalMenuItems(row, buildMenuItems) {
    if (!row?.primary_nfe?.id) {
        return [];
    }

    const customer = row.parties?.find(
        (party) => party.role === 'customer' || party.role === 'client',
    )?.partner;

    const fiscalRow = {
        ...row.primary_nfe,
        type: row.primary_nfe.type ?? 'nfe',
        branch_id: row.primary_nfe.branch_id ?? row.branch_id ?? null,
        partner: row.primary_nfe.partner ?? customer ?? null,
    };

    let items = buildMenuItems(fiscalRow);

    const billResendVisible = Boolean(row.nfe_rejected) && !row.nfe_authorized;

    if (billResendVisible) {
        items = items.filter((item) => item.key !== 'emit');
    }

    return withoutSaleDuplicateFiscalActions(items);
}
