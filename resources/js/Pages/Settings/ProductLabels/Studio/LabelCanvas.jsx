import { clampElement } from '@/Pages/Settings/ProductLabels/labelDesignUtils';

const SCALE = 3.5;
const SNAP_MM = 0.5;
const HANDLE_SIZE = 8;

export function mmToPx(mm) {
    return mm * SCALE;
}

function snapMm(value) {
    return Math.round(value / SNAP_MM) * SNAP_MM;
}

const RESIZE_HANDLES = [
    { mode: 'resize-nw', className: '-left-1 -top-1 cursor-nwse-resize' },
    { mode: 'resize-n', className: 'left-1/2 -top-1 -translate-x-1/2 cursor-ns-resize' },
    { mode: 'resize-ne', className: '-right-1 -top-1 cursor-nesw-resize' },
    { mode: 'resize-e', className: '-right-1 top-1/2 -translate-y-1/2 cursor-ew-resize' },
    { mode: 'resize-se', className: '-right-1 -bottom-1 cursor-nwse-resize' },
    { mode: 'resize-s', className: 'bottom-0 left-1/2 -translate-x-1/2 translate-y-1/2 cursor-ns-resize' },
    { mode: 'resize-sw', className: '-bottom-1 -left-1 cursor-nesw-resize' },
    { mode: 'resize-w', className: '-left-1 top-1/2 -translate-y-1/2 cursor-ew-resize' },
];

function ResizeHandles({ onDragStart, elementId }) {
    return (
        <>
            {RESIZE_HANDLES.map(({ mode, className }) => (
                <button
                    key={mode}
                    type="button"
                    aria-label="Redimensionar"
                    className={`absolute z-10 rounded-sm border border-indigo-600 bg-white shadow-sm hover:bg-indigo-50 ${className}`}
                    style={{ width: HANDLE_SIZE, height: HANDLE_SIZE }}
                    onMouseDown={(e) => {
                        e.stopPropagation();
                        onDragStart(e, elementId, mode);
                    }}
                    onClick={(e) => e.stopPropagation()}
                />
            ))}
        </>
    );
}

function applyDragPatch(origin, mode, dx, dy) {
    let { x, y, w, h } = origin;

    switch (mode) {
        case 'move':
            return {
                x: snapMm(origin.x + dx),
                y: snapMm(origin.y + dy),
                w: origin.w,
                h: origin.h,
            };
        case 'resize-se':
            return { x, y, w: snapMm(origin.w + dx), h: snapMm(origin.h + dy) };
        case 'resize-sw':
            return { x: snapMm(origin.x + dx), y, w: snapMm(origin.w - dx), h: snapMm(origin.h + dy) };
        case 'resize-ne':
            return { x, y: snapMm(origin.y + dy), w: snapMm(origin.w + dx), h: snapMm(origin.h - dy) };
        case 'resize-nw':
            return {
                x: snapMm(origin.x + dx),
                y: snapMm(origin.y + dy),
                w: snapMm(origin.w - dx),
                h: snapMm(origin.h - dy),
            };
        case 'resize-e':
            return { x, y, w: snapMm(origin.w + dx), h: origin.h };
        case 'resize-w':
            return { x: snapMm(origin.x + dx), y, w: snapMm(origin.w - dx), h: origin.h };
        case 'resize-s':
            return { x, y, w: origin.w, h: snapMm(origin.h + dy) };
        case 'resize-n':
            return { x, y: snapMm(origin.y + dy), w: origin.w, h: snapMm(origin.h - dy) };
        default:
            return origin;
    }
}

function mmToPxScaled(mm, scale = 1) {
    return mm * SCALE * scale;
}

const QR_PREVIEW_PATTERN = [
    1, 1, 1, 0, 1, 1, 1,
    1, 0, 1, 0, 1, 0, 1,
    1, 1, 1, 0, 1, 1, 1,
    0, 0, 0, 0, 0, 0, 0,
    1, 0, 1, 1, 0, 1, 0,
    0, 1, 0, 1, 1, 0, 1,
    1, 1, 1, 0, 1, 0, 1,
];

function isImagePreviewUrl(content) {
    return /^https?:\/\//i.test(content) || content.startsWith('/storage/');
}

function ImageElementContent({ content, fit = 'contain', className = '' }) {
    if (isImagePreviewUrl(content)) {
        return (
            <img
                src={content}
                alt=""
                className={`h-full w-full ${className}`}
                style={{ objectFit: fit }}
            />
        );
    }

    return (
        <div className={`flex h-full w-full flex-col items-center justify-center gap-1 bg-gray-100 text-gray-400 ${className}`}>
            <i className="fa-solid fa-image text-sm" aria-hidden />
            <span className="max-w-full truncate px-1 text-[8px]">{content || 'Imagem'}</span>
        </div>
    );
}

function LabelElementPreview({ element, scale = 1 }) {
    const left = mmToPxScaled(element.x, scale);
    const top = mmToPxScaled(element.y, scale);
    const width = mmToPxScaled(element.w, scale);
    const height = mmToPxScaled(element.h, scale);
    const style = element.style ?? {};
    const content = element.content ?? '';
    const baseClass = 'absolute overflow-hidden pointer-events-none';

    if (element.type === 'shape') {
        return (
            <div
                className={`${baseClass} ${style.shape === 'rect' ? 'border border-gray-400' : 'border-t border-gray-500'}`}
                style={{ left, top, width, height: style.shape === 'rect' ? height : Math.max(1, scale) }}
            />
        );
    }

    if (element.type === 'barcode') {
        return (
            <div
                className={`${baseClass} flex flex-col items-center justify-center bg-white p-px`}
                style={{ left, top, width, height }}
            >
                <div className="flex w-full flex-1 items-end justify-center gap-px">
                    {Array.from({ length: 24 }).map((_, i) => (
                        <div
                            key={i}
                            className="bg-gray-900"
                            style={{ width: Math.max(1, (i % 3 === 0 ? 2 : 1) * scale), height: `${40 + (i % 5) * 8}%` }}
                        />
                    ))}
                </div>
                {style.showText !== false && (
                    <span className="truncate text-gray-600" style={{ fontSize: Math.max(6, 8 * scale) }}>
                        {content || '7891234567890'}
                    </span>
                )}
            </div>
        );
    }

    if (element.type === 'qr') {
        return (
            <div
                className={`${baseClass} flex items-center justify-center bg-white p-px`}
                style={{ left, top, width, height }}
            >
                <div
                    className="grid h-full w-full gap-px p-px"
                    style={{ gridTemplateColumns: 'repeat(7, minmax(0, 1fr))' }}
                >
                    {QR_PREVIEW_PATTERN.map((cell, i) => (
                        <div key={i} className={cell ? 'bg-gray-900' : 'bg-transparent'} />
                    ))}
                </div>
            </div>
        );
    }

    if (element.type === 'image') {
        return (
            <div
                className={`${baseClass} bg-white p-px`}
                style={{ left, top, width, height }}
            >
                <ImageElementContent content={content} fit={style.fit ?? 'contain'} />
            </div>
        );
    }

    return (
        <div
            className={`${baseClass} bg-white/70 px-px`}
            style={{
                left,
                top,
                width,
                height,
                fontSize: `${(style.fontSize ?? 9) * scale}pt`,
                fontWeight: style.fontWeight ?? '400',
                textAlign: style.align ?? 'left',
                color: style.color ?? '#111827',
                lineHeight: 1.2,
            }}
        >
            {content || 'Texto'}
        </div>
    );
}

function LabelCellPreview({ elements, scale = 1 }) {
    return (
        <>
            {elements.map((element) => (
                <LabelElementPreview key={element.id} element={element} scale={scale} />
            ))}
        </>
    );
}

function LabelElementView({ element, selected, onSelect, onDragStart }) {
    const left = mmToPx(element.x);
    const top = mmToPx(element.y);
    const width = mmToPx(element.w);
    const height = mmToPx(element.h);
    const style = element.style ?? {};
    const content = element.content ?? '';

    const commonClass = `absolute cursor-move select-none border ${selected ? 'border-indigo-500 ring-2 ring-indigo-300' : 'border-transparent hover:border-gray-300'}`;

    const wrapperProps = {
        className: `${commonClass} group`,
        style: { left, top, width, height },
        onMouseDown: (e) => onDragStart(e, element.id, 'move'),
        onClick: (e) => { e.stopPropagation(); onSelect(element.id); },
    };

    if (element.type === 'shape') {
        return (
            <div
                {...wrapperProps}
                className={`${commonClass} group ${style.shape === 'rect' ? 'border-gray-400 bg-transparent' : 'border-t border-gray-500'}`}
                style={{ left, top, width, height: style.shape === 'rect' ? height : 2 }}
            >
                {selected && <ResizeHandles onDragStart={onDragStart} elementId={element.id} />}
            </div>
        );
    }

    if (element.type === 'barcode') {
        return (
            <div
                {...wrapperProps}
                className={`${commonClass} group flex flex-col items-center justify-center overflow-hidden bg-white/80 p-0.5`}
            >
                <div className="flex w-full flex-1 items-end justify-center gap-0.5 pointer-events-none">
                    {Array.from({ length: 24 }).map((_, i) => (
                        <div key={i} className="bg-gray-900" style={{ width: i % 3 === 0 ? 2 : 1, height: `${40 + (i % 5) * 8}%` }} />
                    ))}
                </div>
                {style.showText !== false && (
                    <span className="truncate text-[8px] text-gray-600 pointer-events-none">{content || '7891234567890'}</span>
                )}
                {selected && <ResizeHandles onDragStart={onDragStart} elementId={element.id} />}
            </div>
        );
    }

    if (element.type === 'qr') {
        return (
            <div
                {...wrapperProps}
                className={`${commonClass} group flex items-center justify-center overflow-hidden bg-white/80 p-0.5`}
            >
                <div
                    className="pointer-events-none grid h-full w-full gap-px p-0.5"
                    style={{ gridTemplateColumns: 'repeat(7, minmax(0, 1fr))' }}
                >
                    {QR_PREVIEW_PATTERN.map((cell, i) => (
                        <div key={i} className={cell ? 'bg-gray-900' : 'bg-transparent'} />
                    ))}
                </div>
                {selected && <ResizeHandles onDragStart={onDragStart} elementId={element.id} />}
            </div>
        );
    }

    if (element.type === 'image') {
        return (
            <div
                {...wrapperProps}
                className={`${commonClass} group overflow-hidden bg-white/80 p-0.5`}
            >
                <ImageElementContent content={content} fit={style.fit ?? 'contain'} className="pointer-events-none" />
                {selected && <ResizeHandles onDragStart={onDragStart} elementId={element.id} />}
            </div>
        );
    }

    return (
        <div
            {...wrapperProps}
            className={`${commonClass} group overflow-hidden bg-white/70 px-0.5`}
            style={{
                left,
                top,
                width,
                height,
                fontSize: `${style.fontSize ?? 9}pt`,
                fontWeight: style.fontWeight ?? '400',
                textAlign: style.align ?? 'left',
                color: style.color ?? '#111827',
                lineHeight: 1.2,
            }}
        >
            <span className="pointer-events-none">{content || 'Texto'}</span>
            {selected && <ResizeHandles onDragStart={onDragStart} elementId={element.id} />}
        </div>
    );
}

export default function LabelCanvas({
    label,
    design,
    selectedId,
    onSelect,
    onChangeElements,
}) {
    const labelWidthMm = Number(label.label_width_mm);
    const labelHeightMm = Number(label.label_height_mm);
    const widthPx = mmToPx(labelWidthMm);
    const heightPx = mmToPx(labelHeightMm);
    const elements = design?.elements ?? [];

    const handleDragStart = (event, elementId, mode) => {
        event.preventDefault();
        event.stopPropagation();
        onSelect(elementId);

        const element = elements.find((item) => item.id === elementId);
        if (!element) {
            return;
        }

        const startX = event.clientX;
        const startY = event.clientY;
        const origin = { x: element.x, y: element.y, w: element.w, h: element.h };

        const onMove = (moveEvent) => {
            const dx = (moveEvent.clientX - startX) / SCALE;
            const dy = (moveEvent.clientY - startY) / SCALE;
            const patch = applyDragPatch(origin, mode, dx, dy);

            onChangeElements(elements.map((item) => (
                item.id === elementId
                    ? clampElement({ ...item, ...patch }, labelWidthMm, labelHeightMm)
                    : item
            )));
        };

        const onUp = () => {
            window.removeEventListener('mousemove', onMove);
            window.removeEventListener('mouseup', onUp);
        };

        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);
    };

    return (
        <div className="flex flex-1 items-center justify-center overflow-auto p-6">
            <div
                className="relative bg-white shadow-lg ring-1 ring-gray-200 dark:ring-gray-700"
                style={{ width: widthPx, height: heightPx }}
                onClick={() => onSelect(null)}
            >
                <div
                    className="pointer-events-none absolute inset-0 opacity-30"
                    style={{
                        backgroundImage: 'linear-gradient(to right, #e5e7eb 1px, transparent 1px), linear-gradient(to bottom, #e5e7eb 1px, transparent 1px)',
                        backgroundSize: `${mmToPx(5)}px ${mmToPx(5)}px`,
                    }}
                />
                {elements.map((element) => (
                    <LabelElementView
                        key={element.id}
                        element={element}
                        selected={selectedId === element.id}
                        onSelect={onSelect}
                        onDragStart={handleDragStart}
                    />
                ))}
            </div>
        </div>
    );
}

export function LabelSheetPreview({ label, design, showSheet }) {
    if (!showSheet) {
        return null;
    }

    const columns = Number(label.columns);
    const rows = Number(label.rows);
    const cellCount = columns * rows;
    const elements = design?.elements ?? [];

    const pageWidthMm = Number(label.page_width_mm);
    const pageHeightMm = Number(label.page_height_mm);
    const cellWidthMm = Number(label.label_width_mm);
    const cellHeightMm = Number(label.label_height_mm);

    const maxWidth = 820;
    const sheetScale = Math.min(1, maxWidth / mmToPx(pageWidthMm));
    const pageWidth = mmToPxScaled(pageWidthMm, sheetScale);
    const pageHeight = mmToPxScaled(pageHeightMm, sheetScale);
    const cellWidth = mmToPxScaled(cellWidthMm, sheetScale);
    const cellHeight = mmToPxScaled(cellHeightMm, sheetScale);

    return (
        <div className="flex min-h-0 flex-1 flex-col overflow-auto bg-gray-100 p-6 dark:bg-gray-950">
            <p className="mb-3 text-center text-xs text-gray-500 dark:text-gray-400">
                Folha {pageWidthMm}×{pageHeightMm} mm — grade {columns}×{rows} ({cellCount} etiquetas)
            </p>
            <div className="flex justify-center">
                <div
                    className="relative shrink-0 bg-white shadow-lg ring-1 ring-gray-200 dark:ring-gray-700"
                    style={{ width: pageWidth, height: pageHeight }}
                >
                    <div
                        className="absolute inset-0 grid"
                        style={{
                            padding: `${mmToPxScaled(label.margin_top_mm, sheetScale)}px ${mmToPxScaled(label.margin_right_mm, sheetScale)}px ${mmToPxScaled(label.margin_bottom_mm, sheetScale)}px ${mmToPxScaled(label.margin_left_mm, sheetScale)}px`,
                            gridTemplateColumns: `repeat(${columns}, ${cellWidth}px)`,
                            gridTemplateRows: `repeat(${rows}, ${cellHeight}px)`,
                            columnGap: mmToPxScaled(label.gap_x_mm, sheetScale),
                            rowGap: mmToPxScaled(label.gap_y_mm, sheetScale),
                        }}
                    >
                        {Array.from({ length: cellCount }).map((_, index) => (
                            <div
                                key={index}
                                className="relative overflow-hidden border border-dashed border-gray-200 bg-white"
                                style={{ width: cellWidth, height: cellHeight }}
                            >
                                <LabelCellPreview elements={elements} scale={sheetScale} />
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}
