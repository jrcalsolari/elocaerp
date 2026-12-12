import { assetStatusLabel } from '@/utils/assetStatus';

export function isSerializedRentalProduct(productId, catalog) {
    return catalog.some(
        (entry) => String(entry.id) === String(productId) && entry.control_mode === 'serialized',
    );
}

export function serialSlotCount(quantity) {
    const qty = Number(quantity || 1);

    if (!Number.isFinite(qty) || qty <= 0) {
        return 1;
    }

    return Math.max(1, Math.round(qty));
}

export function normalizeItemAssetIds(item) {
    const slots = serialSlotCount(item.quantity);
    const current = Array.isArray(item.asset_ids)
        ? [...item.asset_ids]
        : (item.asset_id ? [item.asset_id] : []);

    while (current.length < slots) {
        current.push('');
    }

    return current.slice(0, slots);
}

export function collectSelectedAssetIds(items, excludeItemIndex = null, excludeSlotIndex = null) {
    const ids = [];

    (items || []).forEach((item, itemIndex) => {
        normalizeItemAssetIds(item).forEach((assetId, slotIndex) => {
            if (!assetId) {
                return;
            }

            if (itemIndex === excludeItemIndex && slotIndex === excludeSlotIndex) {
                return;
            }

            ids.push(String(assetId));
        });
    });

    return ids;
}

export function formatAssetOptionLabel(asset) {
    const serial = asset.serial_number || '—';
    const tag = asset.asset_tag ? ` · ${asset.asset_tag}` : '';
    const status = asset.status ? ` (${assetStatusLabel(asset.status)})` : '';

    return `${serial}${tag}${status}`;
}

export function resolveAllocationModeFromItems(items, products) {
    const hasAssetSelection = (items || []).some((item) => {
        if (!item.product_id || !isSerializedRentalProduct(item.product_id, products)) {
            return false;
        }

        return normalizeItemAssetIds(item).some(Boolean);
    });

    return hasAssetSelection ? 'specific' : 'generic';
}

export function itemHasIncompleteAssetSelection(item, products, required) {
    if (!required || !item.product_id || !isSerializedRentalProduct(item.product_id, products)) {
        return false;
    }

    const assetIds = normalizeItemAssetIds(item);

    return assetIds.length !== serialSlotCount(item.quantity) || assetIds.some((assetId) => !assetId);
}
