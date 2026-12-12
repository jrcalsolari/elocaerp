import { resolveStatusTone, statusToneBar, statusToneClasses } from '@/utils/statusTones';
import { usePage } from '@inertiajs/react';

export function useStatusCatalog(entityType) {
    const catalogs = usePage().props.statusCatalogs ?? {};

    if (!entityType) {
        return { options: [], formOptions: [], labels: {}, tones: {}, default: null };
    }

    return catalogs[entityType] ?? { options: [], formOptions: [], labels: {}, tones: {}, default: null };
}

export default function StatusBadge({ value, labels = {}, tones = {}, entityType, size = 'sm' }) {
    const catalog = useStatusCatalog(entityType);
    const resolvedLabels = { ...labels, ...(catalog.labels ?? {}) };
    const resolvedTones = { ...tones, ...(catalog.tones ?? {}) };
    const label = resolvedLabels[value] ?? value ?? '—';
    const tone = resolveStatusTone(resolvedTones[value] ?? 'gray');

    if (size === 'lg') {
        return (
            <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ring-black/5 dark:ring-white/10 ${statusToneClasses[tone]}`}>
                <span className={`h-1.5 w-1.5 rounded-full ${statusToneBar[tone]}`} aria-hidden="true" />
                {label}
            </span>
        );
    }

    return (
        <span className={`rounded-full px-2 py-0.5 text-xs ${statusToneClasses[tone]}`}>
            {label}
        </span>
    );
}
