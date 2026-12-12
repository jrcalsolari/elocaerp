import { useRef } from 'react';
import { handlePasteEvent } from '@/Pages/Settings/PrintLayouts/paste/wordPasteImporter';
import PrintBlockList from '@/Pages/Settings/PrintLayouts/Studio/PrintBlockList';
import {
    getEffectivePageDimensions,
    getRegionBlocks,
    mmToPx,
    pxToMm,
    STUDIO_BAND_EMPTY_MIN_MM,
    STUDIO_SCALE,
} from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';

const MIN_MARGIN_MM = 5;
const MIN_CONTENT_MM = 30;
const MIN_BODY_MM = 40;

function roundMarginMm(value) {
    return Math.round(value * 2) / 2;
}

function clampMarginSide(widthMm, heightMm, margin, side, valueMm) {
    const top = margin.topMm;
    const right = margin.rightMm;
    const bottom = margin.bottomMm;
    const left = margin.leftMm;

    switch (side) {
        case 'top':
            return roundMarginMm(Math.max(MIN_MARGIN_MM, Math.min(valueMm, heightMm - bottom - MIN_CONTENT_MM)));
        case 'bottom':
            return roundMarginMm(Math.max(MIN_MARGIN_MM, Math.min(valueMm, heightMm - top - MIN_CONTENT_MM)));
        case 'left':
            return roundMarginMm(Math.max(MIN_MARGIN_MM, Math.min(valueMm, widthMm - right - MIN_CONTENT_MM)));
        case 'right':
            return roundMarginMm(Math.max(MIN_MARGIN_MM, Math.min(valueMm, widthMm - left - MIN_CONTENT_MM)));
        default:
            return valueMm;
    }
}

function MarginDragHandle({ axis, style, label, onDragDelta, onDragEnd }) {
    const isVertical = axis === 'y';
    const cursor = isVertical ? 'cursor-ns-resize' : 'cursor-ew-resize';

    const startDrag = (event) => {
        if (event.button !== 0) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        let last = isVertical ? event.clientY : event.clientX;
        let dragging = true;
        const previousUserSelect = document.body.style.userSelect;
        const previousCursor = document.body.style.cursor;
        document.body.style.userSelect = 'none';
        document.body.style.cursor = cursor.replace('cursor-', '');

        const onMove = (moveEvent) => {
            if (!dragging) {
                return;
            }
            const current = isVertical ? moveEvent.clientY : moveEvent.clientX;
            const delta = current - last;
            last = current;
            if (delta !== 0) {
                onDragDelta(delta);
            }
        };

        const onUp = () => {
            if (!dragging) {
                return;
            }
            dragging = false;
            window.removeEventListener('mousemove', onMove);
            window.removeEventListener('mouseup', onUp);
            document.body.style.userSelect = previousUserSelect;
            document.body.style.cursor = previousCursor;
            onDragEnd?.();
        };

        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);
    };

    return (
        <div
            role="separator"
            aria-orientation={isVertical ? 'horizontal' : 'vertical'}
            aria-label={label}
            className={`absolute z-50 flex items-center justify-center bg-indigo-500/10 hover:bg-indigo-500/25 ${cursor}`}
            style={{ ...style, touchAction: 'none' }}
            onMouseDown={startDrag}
        >
            <span
                className={`rounded-sm bg-indigo-500/90 shadow-sm ring-1 ring-white/80 ${
                    isVertical ? 'h-1.5 w-16' : 'h-16 w-1.5'
                }`}
                aria-hidden
            />
        </div>
    );
}

function MarginGuides({
    widthPx,
    heightPx,
    widthMm,
    heightMm,
    marginTop,
    marginRight,
    marginBottom,
    marginLeft,
    pageMargin,
    scale,
    interactive = false,
    onMarginChange,
    onMarginChangeEnd,
}) {
    const contentWidth = widthPx - marginLeft - marginRight;
    const contentHeight = heightPx - marginTop - marginBottom;
    const bandClass = 'pointer-events-none absolute z-10 bg-blue-500/10';
    const pageMarginRef = useRef(pageMargin);
    pageMarginRef.current = pageMargin;

    const applyDrag = (side, deltaPx) => {
        if (!onMarginChange) {
            return;
        }

        const deltaMm = pxToMm(deltaPx, scale);
        const margin = pageMarginRef.current;
        let patch;

        if (side === 'top') {
            patch = { topMm: clampMarginSide(widthMm, heightMm, margin, 'top', margin.topMm + deltaMm) };
        } else if (side === 'bottom') {
            patch = { bottomMm: clampMarginSide(widthMm, heightMm, margin, 'bottom', margin.bottomMm - deltaMm) };
        } else if (side === 'left') {
            patch = { leftMm: clampMarginSide(widthMm, heightMm, margin, 'left', margin.leftMm + deltaMm) };
        } else if (side === 'right') {
            patch = { rightMm: clampMarginSide(widthMm, heightMm, margin, 'right', margin.rightMm - deltaMm) };
        } else {
            return;
        }

        pageMarginRef.current = { ...margin, ...patch };
        onMarginChange(patch);
    };

    return (
        <>
            <div className={bandClass} style={{ top: 0, left: 0, width: widthPx, height: marginTop }} aria-hidden />
            <div
                className={bandClass}
                style={{ top: heightPx - marginBottom, left: 0, width: widthPx, height: marginBottom }}
                aria-hidden
            />
            <div
                className={bandClass}
                style={{ top: marginTop, left: 0, width: marginLeft, height: contentHeight }}
                aria-hidden
            />
            <div
                className={bandClass}
                style={{ top: marginTop, left: widthPx - marginRight, width: marginRight, height: contentHeight }}
                aria-hidden
            />
            <div
                className="pointer-events-none absolute z-10 border border-dashed border-blue-500/70"
                style={{
                    top: marginTop,
                    left: marginLeft,
                    width: contentWidth,
                    height: contentHeight,
                }}
                aria-hidden
            />
            {interactive && (
                <>
                    <MarginDragHandle
                        axis="y"
                        label="Arrastar margem superior"
                        style={{ top: marginTop, left: 0, width: widthPx, height: 16, transform: 'translateY(-50%)' }}
                        onDragDelta={(delta) => applyDrag('top', delta)}
                        onDragEnd={onMarginChangeEnd}
                    />
                    <MarginDragHandle
                        axis="y"
                        label="Arrastar margem inferior"
                        style={{ top: heightPx - marginBottom, left: 0, width: widthPx, height: 16, transform: 'translateY(-50%)' }}
                        onDragDelta={(delta) => applyDrag('bottom', delta)}
                        onDragEnd={onMarginChangeEnd}
                    />
                    <MarginDragHandle
                        axis="x"
                        label="Arrastar margem esquerda"
                        style={{ top: marginTop, left: marginLeft, width: 16, height: contentHeight, transform: 'translateX(-50%)' }}
                        onDragDelta={(delta) => applyDrag('left', delta)}
                        onDragEnd={onMarginChangeEnd}
                    />
                    <MarginDragHandle
                        axis="x"
                        label="Arrastar margem direita"
                        style={{ top: marginTop, left: widthPx - marginRight, width: 16, height: contentHeight, transform: 'translateX(-50%)' }}
                        onDragDelta={(delta) => applyDrag('right', delta)}
                        onDragEnd={onMarginChangeEnd}
                    />
                </>
            )}
        </>
    );
}

function VariantToggle({ options, value, onChange }) {
    if (options.length <= 1) {
        return null;
    }

    return (
        <div className="mb-2 flex flex-wrap gap-1" onClick={(e) => e.stopPropagation()}>
            {options.map(({ key, label }) => (
                <button
                    key={key}
                    type="button"
                    className={`rounded px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide ${
                        value === key
                            ? 'bg-indigo-600 text-white'
                            : 'bg-white/80 text-gray-600 hover:bg-white'
                    }`}
                    onClick={() => onChange(key)}
                >
                    {label}
                </button>
            ))}
        </div>
    );
}

function PageRegion({
    label,
    region,
    variant,
    variantOptions,
    onVariantChange,
    blocks,
    isActive,
    onActivate,
    selectedBlockId,
    onSelectBlock,
    onPasteBlocks,
    onReorderBlock,
    onResizeTableColumn,
    onResizeTableColumnEnd,
    onBlockResize,
    onBlockResizeEnd,
    onBlockContentChange,
    activeTableCell,
    onActiveTableCellChange,
    onBlockContextMenu,
    grow = false,
    className = '',
    /** Espaçamento após cabeçalho / antes do rodapé (mm) — igual a headerDistanceMm/footerDistanceMm no HTML/PDF. */
    distanceMm = 0,
    resizeEdge = null,
    onBandResize = null,
    onBandResizeEnd = null,
}) {
    const handlePaste = (event) => {
        if (!isActive) {
            onActivate(region, variant);
        }
        handlePasteEvent(event, (newBlocks) => {
            onPasteBlocks?.(region, variant, newBlocks);
        });
    };

    const zoneLabel = variant !== 'default' && variantOptions.length > 1
        ? `${label} — ${variantOptions.find((o) => o.key === variant)?.label ?? variant}`
        : label;

    const handleBandDrag = (deltaPx) => {
        if (!onBandResize) {
            return;
        }
        onBandResize(region, deltaPx, 0);
    };

    const distancePadStyle = grow
        ? {}
        : region === 'header'
            ? { paddingBottom: `${Math.max(0, Number(distanceMm) || 0)}mm` }
            : region === 'footer'
                ? { paddingTop: `${Math.max(0, Number(distanceMm) || 0)}mm` }
                : {};

    return (
        <section
            role="textbox"
            aria-label={zoneLabel}
            tabIndex={0}
            onClick={() => onActivate(region, variant)}
            onPaste={handlePaste}
            onFocus={() => onActivate(region, variant)}
            className={`relative flex flex-col outline-none transition-colors shrink-0 ${className} ${
                isActive
                    ? 'ring-2 ring-inset ring-indigo-400'
                    : 'hover:ring-1 hover:ring-inset hover:ring-gray-300'
            }`}
            style={{
                ...(grow
                    ? {
                        flex: '1 1 0%',
                        minHeight: 0,
                        height: 'auto',
                        overflow: 'auto',
                    }
                    : {
                        // Altura pelo conteúdo (como HTML/PDF). distanceMm = só o espaçamento.
                        flex: '0 0 auto',
                        height: 'auto',
                        overflow: 'visible',
                        ...distancePadStyle,
                    }),
            }}
        >
            <div
                className={`pointer-events-none absolute left-1.5 top-1.5 z-[3] rounded px-1.5 py-0.5 text-[9px] font-semibold uppercase tracking-wide ${
                    isActive ? 'bg-indigo-600/90 text-white' : 'bg-gray-500/80 text-white'
                }`}
            >
                {zoneLabel}
            </div>

            <div
                className={`px-0.5 pb-2 pt-5 ${region === 'footer' ? 'mt-auto' : ''}`}
            >
                {isActive && variantOptions.length > 1 && (
                    <VariantToggle options={variantOptions} value={variant} onChange={onVariantChange} />
                )}

                <PrintBlockList
                    blocks={blocks}
                    region={region}
                    variant={variant}
                    selectedBlockId={selectedBlockId}
                    onSelectBlock={onSelectBlock}
                    onActivate={onActivate}
                    onPasteBlocks={onPasteBlocks}
                    onReorderBlock={onReorderBlock}
                    onResizeTableColumn={onResizeTableColumn}
                    onResizeTableColumnEnd={onResizeTableColumnEnd}
                    onBlockResize={onBlockResize}
                    onBlockResizeEnd={onBlockResizeEnd}
                    onBlockContentChange={onBlockContentChange}
                    activeTableCell={activeTableCell}
                    onActiveTableCellChange={onActiveTableCellChange}
                    onBlockContextMenu={onBlockContextMenu}
                />
            </div>

            {resizeEdge && onBandResize && (
                <MarginDragHandle
                    axis="y"
                    label={
                        resizeEdge === 'bottom'
                            ? 'Arrastar espaçamento do cabeçalho'
                            : 'Arrastar espaçamento do rodapé'
                    }
                    style={
                        resizeEdge === 'bottom'
                            ? { left: 0, right: 0, bottom: 0, height: 10, width: '100%' }
                            : { left: 0, right: 0, top: 0, height: 10, width: '100%' }
                    }
                    onDragDelta={(delta) => handleBandDrag(resizeEdge === 'bottom' ? delta : -delta)}
                    onDragEnd={onBandResizeEnd}
                />
            )}
        </section>
    );
}

function buildVariantOptions(region, page) {
    if (region === 'body') {
        return [{ key: 'default', label: 'Corpo' }];
    }

    const options = [{ key: 'default', label: 'Todas as páginas' }];

    if (page.differentFirstPage) {
        options.unshift({ key: 'first', label: '1ª página' });
    }

    if (page.differentOddEven) {
        options.push({ key: 'odd', label: 'Ímpares' }, { key: 'even', label: 'Pares' });
    }

    return options;
}

export default function PrintDocumentSurface({
    design,
    activeRegion,
    activeVariant,
    onActivateRegion,
    onVariantChange,
    selectedBlockId,
    onSelectBlock,
    onPasteBlocks,
    onReorderBlock,
    onResizeTableColumn,
    onResizeTableColumnEnd,
    onBlockResize,
    onBlockResizeEnd,
    onBlockContentChange,
    activeTableCell,
    onActiveTableCellChange,
    onBlockContextMenu,
    zoom = 1,
    showGrid = false,
    showMargins = true,
    onMarginChange,
    onMarginChangeEnd,
    onBandResize,
    onBandResizeEnd,
}) {
    const page = design.page;
    const { widthMm, heightMm } = getEffectivePageDimensions(page);
    const scale = STUDIO_SCALE * zoom;
    const widthPx = mmToPx(widthMm, scale);
    const heightPx = mmToPx(heightMm, scale);

    const marginTop = mmToPx(page.margin.topMm, scale);
    const marginRight = mmToPx(page.margin.rightMm, scale);
    const marginBottom = mmToPx(page.margin.bottomMm, scale);
    const marginLeft = mmToPx(page.margin.leftMm, scale);

    const contentHeightPx = heightPx - marginTop - marginBottom;
    const contentHeightMm = heightMm - page.margin.topMm - page.margin.bottomMm;

    const isHeaderActive = activeRegion === 'header';
    const isBodyActive = activeRegion === 'body';
    const isFooterActive = activeRegion === 'footer';

    const headerDisplayVariant = isHeaderActive ? activeVariant : resolveDisplayVariant(design, 'header', page);
    const footerDisplayVariant = isFooterActive ? activeVariant : resolveDisplayVariant(design, 'footer', page);

    const headerBlocks = getRegionBlocks(design, 'header', headerDisplayVariant);
    const bodyBlocks = design.body?.blocks ?? [];
    const footerBlocks = getRegionBlocks(design, 'footer', footerDisplayVariant);

    const headerDistanceMm = Math.max(0, Number(page.headerDistanceMm ?? 12.5));
    const footerDistanceMm = Math.max(0, Number(page.footerDistanceMm ?? 12.5));

    const headerOptions = buildVariantOptions('header', page);
    const footerOptions = buildVariantOptions('footer', page);

    const regionProps = {
        onActivate: onActivateRegion,
        selectedBlockId,
        onSelectBlock,
        onPasteBlocks,
        onReorderBlock,
        onResizeTableColumn,
        onResizeTableColumnEnd,
        onBlockResize,
        onBlockResizeEnd,
        onBlockContentChange,
        activeTableCell,
        onActiveTableCellChange,
        onBlockContextMenu,
    };

    const handleBandResize = (region, deltaPx) => {
        if (!onBandResize) {
            return;
        }

        const deltaMm = pxToMm(deltaPx, scale);
        // Distância = espaçamento (como HTML padding), não altura do conteúdo.
        onBandResize(region, deltaMm, STUDIO_BAND_EMPTY_MIN_MM, {
            contentHeightMm,
            headerHeightMm: headerDistanceMm,
            footerHeightMm: footerDistanceMm,
            minBodyMm: MIN_BODY_MM,
            pageHeightMm: heightMm,
        });
    };

    return (
        <div className="flex flex-1 flex-col overflow-hidden bg-gray-200 dark:bg-gray-800">
            <div className="flex shrink-0 items-center justify-center gap-3 border-b border-gray-300/80 bg-gray-100 px-4 py-1.5 text-[11px] text-gray-500 dark:border-gray-700 dark:bg-gray-900">
                <span className="font-medium text-gray-700 dark:text-gray-300">
                    {widthMm} × {heightMm} mm
                </span>
                <span>·</span>
                <span>{page.orientation === 'landscape' ? 'Paisagem' : 'Retrato'}</span>
                {showMargins && (
                    <>
                        <span>·</span>
                        <span>
                            Margens {page.margin.topMm}/{page.margin.rightMm}/{page.margin.bottomMm}/{page.margin.leftMm} mm
                        </span>
                    </>
                )}
                <span>·</span>
                <span>
                    Arraste as alças azuis nas margens e entre cabeçalho/corpo/rodapé · Clique no texto para digitar · ⋮⋮
                    para reordenar
                </span>
            </div>

            <div className="flex flex-1 justify-center overflow-auto p-6">
                <div className="relative shrink-0" style={{ width: widthPx, height: heightPx }}>
                    <div
                        className="relative overflow-hidden bg-white shadow-xl ring-1 ring-gray-300/80 dark:bg-white dark:ring-gray-600"
                        style={{
                            width: widthPx,
                            height: heightPx,
                            boxSizing: 'border-box',
                            paddingTop: marginTop,
                            paddingRight: marginRight,
                            paddingBottom: marginBottom,
                            paddingLeft: marginLeft,
                            background: page.backgroundGradient
                                ? `linear-gradient(${page.backgroundGradient.angle ?? 135}deg, ${page.backgroundGradient.from}, ${page.backgroundGradient.to})`
                                : (page.background || '#ffffff'),
                        }}
                    >
                        {page.headerBand?.fill && (
                            <div
                                className="pointer-events-none absolute left-0 right-0 top-0 z-[1]"
                                style={{
                                    height: mmToPx(page.headerBand.heightMm ?? 8, scale),
                                    background: page.headerBand.fill,
                                }}
                                aria-hidden
                            />
                        )}
                        {page.footerBand?.fill && (
                            <div
                                className="pointer-events-none absolute bottom-0 left-0 right-0 z-[1]"
                                style={{
                                    height: mmToPx(page.footerBand.heightMm ?? 8, scale),
                                    background: page.footerBand.fill,
                                }}
                                aria-hidden
                            />
                        )}
                        <div
                            className="relative z-[2] flex min-h-0 flex-col overflow-hidden"
                            style={{
                                height: contentHeightPx,
                                maxHeight: contentHeightPx,
                                backgroundImage: showGrid
                                    ? `linear-gradient(to right, rgba(99,102,241,0.08) 1px, transparent 1px), linear-gradient(to bottom, rgba(99,102,241,0.08) 1px, transparent 1px)`
                                    : undefined,
                                backgroundSize: showGrid ? `${mmToPx(5, scale)}px ${mmToPx(5, scale)}px` : undefined,
                            }}
                        >
                            <PageRegion
                                label="Cabeçalho"
                                region="header"
                                variant={headerDisplayVariant}
                                variantOptions={headerOptions}
                                onVariantChange={(v) => onVariantChange?.('header', v)}
                                blocks={headerBlocks}
                                isActive={isHeaderActive}
                                distanceMm={headerDistanceMm}
                                className="border-b border-sky-200/80 bg-sky-50/40"
                                resizeEdge="bottom"
                                onBandResize={onBandResize ? handleBandResize : null}
                                onBandResizeEnd={onBandResizeEnd}
                                {...regionProps}
                            />

                            <PageRegion
                                label="Corpo do documento"
                                region="body"
                                variant="default"
                                variantOptions={[{ key: 'default', label: 'Corpo' }]}
                                onVariantChange={() => {}}
                                blocks={bodyBlocks}
                                isActive={isBodyActive}
                                grow
                                className="bg-white"
                                {...regionProps}
                            />

                            <PageRegion
                                label="Rodapé"
                                region="footer"
                                variant={footerDisplayVariant}
                                variantOptions={footerOptions}
                                onVariantChange={(v) => onVariantChange?.('footer', v)}
                                blocks={footerBlocks}
                                isActive={isFooterActive}
                                distanceMm={footerDistanceMm}
                                className="border-t border-sky-200/80 bg-sky-50/40"
                                resizeEdge="top"
                                onBandResize={onBandResize ? handleBandResize : null}
                                onBandResizeEnd={onBandResizeEnd}
                                {...regionProps}
                            />
                        </div>

                        {showMargins && (
                            <MarginGuides
                                widthPx={widthPx}
                                heightPx={heightPx}
                                widthMm={widthMm}
                                heightMm={heightMm}
                                marginTop={marginTop}
                                marginRight={marginRight}
                                marginBottom={marginBottom}
                                marginLeft={marginLeft}
                                pageMargin={page.margin}
                                scale={scale}
                                interactive={!!onMarginChange}
                                onMarginChange={onMarginChange}
                                onMarginChangeEnd={onMarginChangeEnd}
                            />
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}

function resolveDisplayVariant(design, region, page) {
    if (page.differentFirstPage) {
        const firstBlocks = getRegionBlocks(design, region, 'first');
        if (firstBlocks.length > 0) {
            return 'first';
        }
    }

    return 'default';
}
