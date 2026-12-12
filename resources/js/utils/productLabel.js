export function formatProductLabel(product, fallback = '') {
    const name = String(product?.name ?? '').trim();
    const sku = String(product?.sku ?? '').trim();

    if (name && sku) {
        return `${name} (${sku})`;
    }

    return name || sku || fallback;
}
