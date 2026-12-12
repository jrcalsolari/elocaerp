const STORAGE_PREFIX = 'locerp.reportFilterPresets';

function storageKey(tenantId, userId, reportId) {
    return `${STORAGE_PREFIX}:${tenantId ?? 'tenant'}:${userId ?? 'user'}:${reportId}`;
}

export function loadReportFilterPresets({ tenantId, userId, reportId }) {
    if (!reportId) {
        return [];
    }

    try {
        const raw = localStorage.getItem(storageKey(tenantId, userId, reportId));
        const parsed = raw ? JSON.parse(raw) : [];

        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function saveReportFilterPreset({ tenantId, userId, reportId, name, snapshot }) {
    if (!reportId || !name?.trim()) {
        return [];
    }

    const presets = loadReportFilterPresets({ tenantId, userId, reportId }).filter(
        (item) => item.name !== name.trim(),
    );

    presets.unshift({
        name: name.trim(),
        snapshot,
        savedAt: Date.now(),
    });

    const trimmed = presets.slice(0, 20);

    try {
        localStorage.setItem(storageKey(tenantId, userId, reportId), JSON.stringify(trimmed));
    } catch {
        // ignore quota errors
    }

    return trimmed;
}

export function deleteReportFilterPreset({ tenantId, userId, reportId, name }) {
    const presets = loadReportFilterPresets({ tenantId, userId, reportId }).filter(
        (item) => item.name !== name,
    );

    try {
        localStorage.setItem(storageKey(tenantId, userId, reportId), JSON.stringify(presets));
    } catch {
        // ignore
    }

    return presets;
}
