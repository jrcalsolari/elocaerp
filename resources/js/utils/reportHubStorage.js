const RECENTS_KEY = 'reportHub.recents';
const FAVORITES_KEY = 'reportHub.favorites';
const LAST_FILTERS_PREFIX = 'reportHub.lastFilters';

export function loadReportRecents(limit = 4) {
    try {
        const raw = localStorage.getItem(RECENTS_KEY);
        const parsed = raw ? JSON.parse(raw) : [];

        return (Array.isArray(parsed) ? parsed : []).slice(0, limit);
    } catch {
        return [];
    }
}

export function pushReportRecent(reportId, label) {
    if (!reportId) {
        return;
    }

    const entry = { id: reportId, label: label ?? reportId, at: Date.now() };
    const next = [
        entry,
        ...loadReportRecents(50).filter((item) => item.id !== reportId),
    ].slice(0, 12);

    try {
        localStorage.setItem(RECENTS_KEY, JSON.stringify(next));
    } catch {
        // ignore
    }
}

export function loadReportFavorites() {
    try {
        const raw = localStorage.getItem(FAVORITES_KEY);
        const parsed = raw ? JSON.parse(raw) : [];

        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function toggleReportFavorite(reportId, label) {
    if (!reportId) {
        return loadReportFavorites();
    }

    const favorites = loadReportFavorites();
    const exists = favorites.some((item) => item.id === reportId);
    const next = exists
        ? favorites.filter((item) => item.id !== reportId)
        : [{ id: reportId, label: label ?? reportId }, ...favorites];

    try {
        localStorage.setItem(FAVORITES_KEY, JSON.stringify(next));
    } catch {
        // ignore
    }

    return next;
}

export function isReportFavorite(reportId) {
    return loadReportFavorites().some((item) => item.id === reportId);
}

export function saveReportLastFilters(reportId, filters) {
    if (!reportId) {
        return;
    }

    try {
        sessionStorage.setItem(`${LAST_FILTERS_PREFIX}:${reportId}`, JSON.stringify(filters ?? {}));
    } catch {
        // ignore
    }
}

export function loadReportLastFilters(reportId) {
    if (!reportId) {
        return null;
    }

    try {
        const raw = sessionStorage.getItem(`${LAST_FILTERS_PREFIX}:${reportId}`);

        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}
