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
    fallbackPrice = 0,
}) {
    const isRentalIntent = commercialIntent === 'rental';
    const tableId = isRentalIntent
        ? (rentalPriceTables.find((table) => table.is_default)?.id
            ?? rentalPriceTables[0]?.id
            ?? '')
        : priceTableId;
    const items = isRentalIntent ? rentalPriceTableItems : priceTableItems;
    const table = [...priceTables, ...rentalPriceTables].find(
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

export function defaultPriceTableId(priceTables = []) {
    return priceTables.find((table) => table.is_default)?.id
        ?? priceTables[0]?.id
        ?? '';
}

export function filterPriceTablesByPurpose(priceTables = [], purpose) {
    return priceTables.filter((table) => table.purpose === purpose);
}
