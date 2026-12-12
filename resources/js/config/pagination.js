export const LIST_PER_PAGE_OPTIONS = [5, 10, 20, 50, 100];
export const LIST_DEFAULT_PER_PAGE = 10;
export const LIST_PER_PAGE_STORAGE_KEY = 'gestaohub-list-per-page';

export function readStoredPerPage() {
    if (typeof window === 'undefined') {
        return null;
    }

    const stored = Number.parseInt(localStorage.getItem(LIST_PER_PAGE_STORAGE_KEY) ?? '', 10);

    return LIST_PER_PAGE_OPTIONS.includes(stored) ? stored : null;
}

export function storePerPage(value) {
    if (typeof window === 'undefined') {
        return;
    }

    if (!LIST_PER_PAGE_OPTIONS.includes(Number(value))) {
        return;
    }

    localStorage.setItem(LIST_PER_PAGE_STORAGE_KEY, String(value));
}
