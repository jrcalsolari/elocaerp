export const statusToneClasses = {
    green: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
    amber: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    blue: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
    indigo: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
    red: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
    emerald: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
    purple: 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-300',
    gray: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
};

export const statusToneBar = {
    green: 'bg-green-500',
    amber: 'bg-amber-500',
    blue: 'bg-blue-500',
    indigo: 'bg-indigo-500',
    red: 'bg-red-500',
    emerald: 'bg-emerald-500',
    purple: 'bg-violet-500',
    gray: 'bg-gray-400',
};

export const statusToneBorder = {
    green: 'border-l-green-500',
    amber: 'border-l-amber-500',
    blue: 'border-l-blue-500',
    indigo: 'border-l-indigo-500',
    red: 'border-l-red-500',
    emerald: 'border-l-emerald-500',
    purple: 'border-l-violet-500',
    gray: 'border-l-gray-400',
};

export const statusToneSoft = {
    green: 'bg-green-50/80 dark:bg-green-950/30',
    amber: 'bg-amber-50/80 dark:bg-amber-950/30',
    blue: 'bg-blue-50/80 dark:bg-blue-950/30',
    indigo: 'bg-indigo-50/80 dark:bg-indigo-950/30',
    red: 'bg-red-50/80 dark:bg-red-950/30',
    emerald: 'bg-emerald-50/80 dark:bg-emerald-950/30',
    purple: 'bg-violet-50/80 dark:bg-violet-950/30',
    gray: 'bg-gray-50/90 dark:bg-gray-900/40',
};

export function resolveStatusTone(tone) {
    return statusToneClasses[tone] ? tone : 'gray';
}

/** Cores de situação podem ser token (green, amber…) ou hex (#rrggbb). */
export function isHexColor(value) {
    return /^#[0-9a-f]{6}$/i.test(String(value ?? '').trim());
}

function hexToRgb(hex) {
    const raw = String(hex).replace('#', '');

    return [0, 2, 4].map((offset) => parseInt(raw.slice(offset, offset + 2), 16));
}

function relativeLuminance([r, g, b]) {
    const channel = (value) => {
        const c = value / 255;

        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };

    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

function mix([r, g, b], [r2, g2, b2], weight) {
    return [r, g, b].map((value, index) => Math.round(value * (1 - weight) + [r2, g2, b2][index] * weight));
}

function toHex(rgb) {
    return `#${rgb.map((value) => value.toString(16).padStart(2, '0')).join('')}`;
}

/** Razão de contraste WCAG entre duas cores hex (1 a 21). */
export function contrastRatio(foreground, background) {
    const a = relativeLuminance(hexToRgb(foreground));
    const b = relativeLuminance(hexToRgb(background));

    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

/**
 * Cores derivadas de um hex para badge/kanban: fundo suave, texto escurecido até ficar legível
 * (WCAG AA ≥ 4.5) e variantes para o tema escuro.
 */
export function hexStatusPalette(hex) {
    const base = hexToRgb(hex);
    const background = mix(base, [255, 255, 255], 0.86);
    let text = mix(base, [0, 0, 0], 0.35);

    for (let step = 0; step < 6 && contrastRatio(toHex(text), toHex(background)) < 4.5; step += 1) {
        text = mix(text, [0, 0, 0], 0.25);
    }

    return {
        solid: hex,
        background: toHex(background),
        text: toHex(text),
        darkBackground: `rgba(${base.join(',')}, 0.22)`,
        darkText: toHex(mix(base, [255, 255, 255], 0.45)),
        contrast: contrastRatio(toHex(text), toHex(background)),
    };
}

/** Estilo inline (claro/escuro via CSS vars) para uma cor hex; null para tokens. */
export function statusToneStyle(tone) {
    if (!isHexColor(tone)) {
        return null;
    }

    const palette = hexStatusPalette(tone);

    return {
        '--status-bg': palette.background,
        '--status-fg': palette.text,
        '--status-bg-dark': palette.darkBackground,
        '--status-fg-dark': palette.darkText,
        '--status-solid': palette.solid,
    };
}

/** Classes que consomem as CSS vars de statusToneStyle. */
export const statusHexClasses = 'bg-[var(--status-bg)] text-[var(--status-fg)] dark:bg-[var(--status-bg-dark)] dark:text-[var(--status-fg-dark)]';
export const statusHexBar = 'bg-[var(--status-solid)]';
