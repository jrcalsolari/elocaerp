import { formatDate, toCalendarDateInput } from '@/utils/datetime';

export function normalizePeriodBrackets(brackets = []) {
    return [...new Set(
        (brackets ?? [])
            .map((days) => Number(days))
            .filter((days) => Number.isFinite(days) && days > 0),
    )].sort((a, b) => a - b);
}

export function daysBetweenInclusive(start, end) {
    if (!start || !end) {
        return 0;
    }

    const startMs = new Date(`${start}T00:00:00`).getTime();
    const endMs = new Date(`${end}T00:00:00`).getTime();

    if (Number.isNaN(startMs) || Number.isNaN(endMs) || endMs < startMs) {
        return 0;
    }

    return Math.round((endMs - startMs) / 86400000) + 1;
}

export function resolvePeriodPrice(periods = [], days = null) {
    if (!periods?.length) {
        return null;
    }

    const sorted = [...periods].sort((a, b) => Number(a.up_to_days) - Number(b.up_to_days));
    const targetDays = Number(days);

    if (Number.isFinite(targetDays) && targetDays > 0) {
        const match = sorted.find((period) => Number(period.up_to_days) >= targetDays);

        if (match) {
            return Number(match.unit_price);
        }

        return Number(sorted[sorted.length - 1].unit_price);
    }

    return null;
}

export function findPriceTableItem(priceTableItems, priceTableId, productId) {
    if (!priceTableId || !productId) {
        return null;
    }

    return priceTableItems.find(
        (entry) => String(entry.price_table_id) === String(priceTableId)
            && String(entry.product_id) === String(productId),
    ) ?? null;
}

/**
 * Vigência da tabela na data de referência do documento (emissão ou início; hoje quando vazia).
 * É a mesma regra do backend (`PriceTable::scopeValidOn` / `PriceTableInForce`).
 */
export function priceTableValidityOn(table, referenceDate = '') {
    if (!table) {
        return 'current';
    }

    if (table.unavailable) {
        return 'inactive';
    }

    const date = referenceDate || toCalendarDateInput();

    if (table.valid_from && date < String(table.valid_from).slice(0, 10)) {
        return 'upcoming';
    }

    if (table.valid_until && date > String(table.valid_until).slice(0, 10)) {
        return 'expired';
    }

    return 'current';
}

export function isPriceTableValidOn(table, referenceDate = '') {
    return priceTableValidityOn(table, referenceDate) === 'current';
}

/**
 * Opções do seletor de tabela: só as vigentes na data do documento (QA2-COM-020). A tabela já escolhida
 * fica na lista mesmo fora da vigência, com a marcação "vencida"/"futura" (QA2-COM-012).
 */
export function priceTableOptionsOn(priceTables = [], referenceDate = '', selectedId = '') {
    return priceTables
        .filter((table) => isPriceTableValidOn(table, referenceDate) || String(table.id) === String(selectedId))
        .map((table) => {
            const validity = priceTableValidityOn(table, referenceDate);
            // QA2-X-009: a padrão fica marcada na lista, para quem escolheu "Preço do cadastro" saber voltar.
            const marks = [
                table.is_default ? 'padrão' : null,
                { expired: 'vencida', upcoming: 'futura', inactive: 'inativa' }[validity] ?? null,
            ].filter(Boolean);

            return marks.length > 0 ? { ...table, name: `${table.name} (${marks.join(', ')})` } : table;
        });
}

/**
 * Aviso de fonte de preço: tabela escolhida fora da vigência ou padrão fora da vigência (QA2-COM-012/013).
 */
export function priceTableNotice(priceTables = [], selectedId = '', referenceDate = '') {
    const dateLabel = formatDate(referenceDate || toCalendarDateInput());
    const selected = selectedId
        ? priceTables.find((table) => String(table.id) === String(selectedId))
        : null;

    if (selected && !isPriceTableValidOn(selected, referenceDate)) {
        const validity = priceTableValidityOn(selected, referenceDate);

        if (validity === 'inactive') {
            return `A tabela “${selected.name}” está inativa ou foi excluída: os preços já gravados ficam, e itens novos usam o preço do cadastro. Escolha uma tabela vigente para reprecificar.`;
        }

        return validity === 'expired'
            ? `A tabela “${selected.name}” venceu em ${formatDate(selected.valid_until)}: os preços já gravados ficam, e itens novos usam o preço do cadastro. Escolha uma tabela vigente para reprecificar.`
            : `A tabela “${selected.name}” só vale a partir de ${formatDate(selected.valid_from)}: itens usam o preço do cadastro.`;
    }

    const configuredDefault = priceTables.find((table) => table.is_default);

    if (!selectedId && configuredDefault && !isPriceTableValidOn(configuredDefault, referenceDate)) {
        return `A tabela padrão “${configuredDefault.name}” não vale em ${dateLabel}: os preços vêm do cadastro do produto.`;
    }

    return null;
}

export function resolveUnitPrice({
    productId,
    priceTableId = '',
    priceTableItems = [],
    priceTables = [],
    rentalPriceTableItems = [],
    rentalPriceTables = [],
    commercialIntent = 'sale',
    startDate = '',
    endDate = '',
    referenceDate = '',
    fallbackPrice = 0,
}) {
    const isRentalIntent = commercialIntent === 'rental';
    const allTables = [...priceTables, ...rentalPriceTables];
    const chosenTable = priceTableId
        ? allTables.find((entry) => String(entry.id) === String(priceTableId))
        : null;
    // Tabela fora da vigência na data do documento não precifica (QA2-COM-012): cai no preço do cadastro.
    // Tabela que não está no catálogo (inativa ou excluída) também não precifica.
    const chosenInForce = chosenTable ? isPriceTableValidOn(chosenTable, referenceDate) : false;
    // Item de locação usa a tabela escolhida quando ela é de locação (form de locação); senão, a padrão de locação vigente.
    const tableId = isRentalIntent
        ? (chosenTable?.purpose === 'rental'
            ? (chosenInForce ? priceTableId : '')
            : defaultPriceTableId(rentalPriceTables, referenceDate))
        : (chosenInForce ? priceTableId : '');
    const items = [...priceTableItems, ...rentalPriceTableItems];
    const table = allTables.find(
        (entry) => String(entry.id) === String(tableId),
    );
    const tableItem = findPriceTableItem(items, tableId, productId);

    if (tableItem) {
        if (table?.purpose === 'rental' || isRentalIntent) {
            const days = daysBetweenInclusive(startDate, endDate);
            const periodPrice = resolvePeriodPrice(tableItem.periods, days);

            if (periodPrice !== null) {
                return periodPrice;
            }
        }

        if (tableItem.unit_price !== null && tableItem.unit_price !== '') {
            return Number(tableItem.unit_price);
        }
    }

    return Number(fallbackPrice ?? 0);
}

/**
 * Padrão vigente na data do documento. Padrão fora da vigência = sem tabela (preço do cadastro, com aviso);
 * nunca a primeira tabela da lista (QA2-COM-013).
 */
export function defaultPriceTableId(priceTables = [], referenceDate = '') {
    return priceTables.find((table) => table.is_default && isPriceTableValidOn(table, referenceDate))?.id ?? '';
}

export function filterPriceTablesByPurpose(priceTables = [], purpose) {
    return priceTables.filter((table) => table.purpose === purpose);
}
