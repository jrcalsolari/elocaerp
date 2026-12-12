import { assetStatusLabels as baseLabels } from '@/config/constants';

/** @typedef {'green'|'amber'|'blue'|'indigo'|'red'|'gray'} AssetStatusTone */

export const assetStatusLabels = {
    ...baseLabels,
    /** Legado do demo — equivalente a with_client */
    rented: baseLabels.with_client ?? 'Com cliente',
};

/** @type {Record<string, string>} */
export const assetStatusBadgeClass = {
    available: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
    reserved: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    allocated: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
    with_client: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
    rented: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
    maintenance: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
    sold: 'bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
};

/**
 * @param {string|null|undefined} status
 * @param {Array<{value?: string, id?: string, label?: string, name?: string}>|null|undefined} [catalog]
 */
export function assetStatusLabel(status, catalog = null) {
    if (!status) {
        return '—';
    }

    const fromCatalog = catalog?.find(
        (entry) => String(entry.value ?? entry.id) === String(status),
    );

    if (fromCatalog?.label ?? fromCatalog?.name) {
        return fromCatalog.label ?? fromCatalog.name;
    }

    return assetStatusLabels[status] ?? status.replace(/_/g, ' ');
}

/**
 * @param {string|null|undefined} status
 */
export function assetStatusBadgeToneClass(status) {
    if (!status) {
        return assetStatusBadgeClass.sold;
    }

    return assetStatusBadgeClass[status] ?? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300';
}

/**
 * @param {Array<{value?: string, id?: string, label?: string, name?: string}>|null|undefined} [catalog]
 */
export function buildAssetStatusLabelMap(catalog = null) {
    const map = { ...assetStatusLabels };

    (catalog ?? []).forEach((entry) => {
        const key = entry.value ?? entry.id;
        const label = entry.label ?? entry.name;

        if (key && label) {
            map[String(key)] = label;
        }
    });

    return map;
}
