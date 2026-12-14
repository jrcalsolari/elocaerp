import Icon from '@/Components/Icon';
import {
    resolveStatusTone,
    statusHexBar,
    statusHexClasses,
    statusToneBar,
    statusToneClasses,
    statusToneStyle,
} from '@/utils/statusTones';
import { usePage } from '@inertiajs/react';

export function useStatusCatalog(entityType) {
    const catalogs = usePage().props.statusCatalogs ?? {};

    if (!entityType) {
        return { options: [], formOptions: [], labels: {}, tones: {}, default: null };
    }

    return catalogs[entityType] ?? { options: [], formOptions: [], labels: {}, tones: {}, default: null };
}

/**
 * Badge de situação. A cor pode ser token (green, amber…) ou hex (#rrggbb, com texto ajustado
 * para contraste WCAG). `color`/`label`/`icon` explícitos têm precedência sobre o catálogo.
 */
export default function StatusBadge({ value, labels = {}, tones = {}, entityType, size = 'sm', label: explicitLabel, color, icon, title }) {
    const catalog = useStatusCatalog(entityType);
    const resolvedLabels = { ...labels, ...(catalog.labels ?? {}) };
    const resolvedTones = { ...tones, ...(catalog.tones ?? {}) };
    const label = explicitLabel ?? resolvedLabels[value] ?? value ?? '—';
    const rawTone = color ?? resolvedTones[value] ?? 'gray';
    const hexStyle = statusToneStyle(rawTone);
    const tone = resolveStatusTone(rawTone);
    const toneClasses = hexStyle ? statusHexClasses : statusToneClasses[tone];
    const barClasses = hexStyle ? statusHexBar : statusToneBar[tone];

    if (size === 'lg') {
        return (
            <span
                title={title}
                style={hexStyle ?? undefined}
                className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ring-black/5 dark:ring-white/10 ${toneClasses}`}
            >
                {icon ? <Icon name={icon} className="text-[0.7rem]" /> : <span className={`h-1.5 w-1.5 rounded-full ${barClasses}`} aria-hidden="true" />}
                {label}
            </span>
        );
    }

    return (
        <span title={title} style={hexStyle ?? undefined} className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs ${toneClasses}`}>
            {icon && <Icon name={icon} className="text-[0.65rem]" />}
            {label}
        </span>
    );
}
