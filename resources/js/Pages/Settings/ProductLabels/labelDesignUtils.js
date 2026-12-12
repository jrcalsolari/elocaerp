export function normalizeDesign(design) {
    return {
        version: 1,
        elements: Array.isArray(design?.elements) ? design.elements : [],
    };
}

export function createElement(type, labelWidthMm, labelHeightMm, options = {}) {
    const id = `${type}-${crypto.randomUUID().slice(0, 8)}`;
    const shapeKind = options.shape ?? 'line';

    const defaults = {
        text: {
            content: '{{campo}}',
            w: Math.min(60, labelWidthMm - 4),
            h: 6,
            style: { fontSize: 9, fontWeight: '700', align: 'left', color: '#111827' },
        },
        barcode: {
            content: '{{codigo}}',
            w: Math.min(55, labelWidthMm - 4),
            h: 12,
            style: { symbology: 'auto', showText: true },
        },
        qr: {
            content: '{{codigo}}',
            w: 15,
            h: 15,
            style: {},
        },
        image: {
            content: '{{produto.imagem}}',
            w: Math.min(20, labelWidthMm - 4),
            h: Math.min(12, labelHeightMm - 4),
            style: { fit: 'contain' },
        },
        shape: {
            content: '',
            w: shapeKind === 'rect'
                ? Math.min(30, labelWidthMm - 4)
                : Math.min(40, labelWidthMm - 4),
            h: shapeKind === 'rect'
                ? Math.min(12, labelHeightMm - 4)
                : 1,
            style: { shape: shapeKind },
        },
    };

    const base = defaults[type] ?? defaults.text;

    return {
        id,
        type,
        x: 2,
        y: 2,
        w: base.w,
        h: base.h,
        content: base.content,
        style: base.style,
    };
}

export function snapMm(value, step = 1) {
    return Math.round(value / step) * step;
}

export function clampElement(element, labelWidthMm, labelHeightMm) {
    const x = Math.max(0, Math.min(element.x, labelWidthMm - 1));
    const y = Math.max(0, Math.min(element.y, labelHeightMm - 1));
    const w = Math.max(1, Math.min(element.w, labelWidthMm - x));
    const h = Math.max(0.5, Math.min(element.h, labelHeightMm - y));

    return { ...element, x, y, w, h };
}
