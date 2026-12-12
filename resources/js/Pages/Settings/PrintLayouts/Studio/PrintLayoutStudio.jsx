import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import PrintLayoutStudioAssistant from '@/Components/Ai/PrintLayoutStudioAssistant';
import { absoluteRoute, STUDIO_PRINT_PREVIEW_Z_INDEX, usePrintPreview } from '@/Components/PrintPreviewModal';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import PrintBlockContextMenu from '@/Pages/Settings/PrintLayouts/Studio/PrintBlockContextMenu';
import PrintDocumentSurface from '@/Pages/Settings/PrintLayouts/Studio/PrintDocumentSurface';
import PrintFormatToolbar from '@/Pages/Settings/PrintLayouts/Studio/PrintFormatToolbar';
import PrintPageSetupDialog from '@/Pages/Settings/PrintLayouts/Studio/PrintPageSetupDialog';
import PrintLayoutElementPalette from '@/Pages/Settings/PrintLayouts/Studio/PrintLayoutElementPalette';
import PrintLayoutElementInspector from '@/Pages/Settings/PrintLayouts/Studio/PrintLayoutElementInspector';
import {
    createPageBreak,
    createPlaceholder,
    createTable,
    deleteBlockFromRegion,
    designsEqual,
    duplicateBlockInRegion,
    findBlockContext,
    getRegionBlocks,
    getTableToolbarSelection,
    applyToolbarPatchToTable,
    insertBlockInRegion,
    moveBlockByOffset,
    moveBlockDeep,
    moveBlockToRegion,
    normalizeDesign,
    resizeTableColumnPair,
    setRegionBlocks,
    updateBlockInRegion,
} from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';
import { Head, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

function defaultVariantForRegion(design, region) {
    if (region === 'body') {
        return 'default';
    }

    if (design.page.differentFirstPage) {
        return 'first';
    }

    return 'default';
}

function applyRunPatchToBlock(block, patch) {
    const { align, lineHeight, ...runPatch } = patch;

    if (block.type === 'paragraph') {
        return {
            ...block,
            ...(align !== undefined ? { align } : {}),
            ...(lineHeight !== undefined ? { lineHeight } : {}),
            runs: (block.runs ?? []).map((run) => (
                run.type === 'placeholder' ? run : { ...run, ...runPatch }
            )),
        };
    }

    if (block.type === 'list') {
        return {
            ...block,
            ...(align !== undefined ? { align } : {}),
            ...(lineHeight !== undefined ? { lineHeight } : {}),
            items: (block.items ?? []).map((item) => ({
                ...item,
                runs: (item.runs ?? []).map((run) => (
                    run.type === 'placeholder' ? run : { ...run, ...runPatch }
                )),
            })),
        };
    }

    return block;
}

function getToolbarSelection(block, activeTableCell = null) {
    if (!block) {
        return null;
    }

    if (block.type === 'table') {
        return getTableToolbarSelection(block, activeTableCell);
    }

    if (block.type === 'paragraph') {
        return { run: block.runs?.[0], align: block.align, lineHeight: block.lineHeight };
    }

    if (block.type === 'list') {
        return { run: block.items?.[0]?.runs?.[0], align: block.align, lineHeight: block.lineHeight };
    }

    return null;
}

export default function PrintLayoutStudio({
    layout,
    fieldCatalog = [],
    tableSources = [],
    tableFieldCatalog = {},
    documentTypeLabel = null,
    pdfPreviewUrl: pdfPreviewUrlProp = null,
    onClose = null,
}) {
    const savedDesignRef = useRef(normalizeDesign(layout.design));
    const [design, setDesign] = useState(() => normalizeDesign(layout.design));
    const [history, setHistory] = useState([normalizeDesign(layout.design)]);
    const [historyIndex, setHistoryIndex] = useState(0);
    const [selectedBlockId, setSelectedBlockId] = useState(null);
    const [activeRegion, setActiveRegion] = useState('body');
    const [activeVariant, setActiveVariant] = useState('default');
    const [pageSetupOpen, setPageSetupOpen] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [zoom, setZoom] = useState(1);
    const [showGrid, setShowGrid] = useState(false);
    const [showMargins, setShowMargins] = useState(true);
    const [hasLiveEdit, setHasLiveEdit] = useState(false);
    const [activeTableCell, setActiveTableCell] = useState(null);
    const [blockContextMenu, setBlockContextMenu] = useState(null);

    const form = useForm({ design });
    const { open: openPrintPreview } = usePrintPreview();

    const designRef = useRef(design);
    designRef.current = design;
    const selectionRef = useRef({
        selectedBlockId,
        activeRegion,
        activeVariant,
    });
    selectionRef.current = {
        selectedBlockId,
        activeRegion,
        activeVariant,
    };

    const getAssistantDesign = useCallback(() => designRef.current, []);
    const getAssistantSelection = useCallback(() => ({
        selectedBlockId: selectionRef.current.selectedBlockId,
        activeRegion: selectionRef.current.activeRegion,
        activeVariant: selectionRef.current.activeVariant,
    }), []);

    useEffect(() => {
        const next = normalizeDesign(layout.design);
        savedDesignRef.current = next;
        setDesign(next);
        setHistory([next]);
        setHistoryIndex(0);
        setDirty(false);
        setSelectedBlockId(null);
        setHasLiveEdit(false);
        form.setData('design', next);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- sync only when server layout design changes
    }, [layout.id, layout.updated_at]);

    const previewUrl = absoluteRoute('settings.print-layouts.preview', layout.id);
    const pdfPreviewUrl = pdfPreviewUrlProp
        || `${previewUrl}${previewUrl.includes('?') ? '&' : '?'}format=pdf`;

    const syncDirty = useCallback((nextDesign) => {
        setDirty(!designsEqual(nextDesign, savedDesignRef.current));
    }, []);

    const historyIndexRef = useRef(0);
    historyIndexRef.current = historyIndex;
    const liveEditSessionRef = useRef(null);

    const pushHistory = useCallback((snapshot) => {
        const normalized = normalizeDesign(snapshot);
        const index = historyIndexRef.current;
        setHistory((prev) => [...prev.slice(0, index + 1), normalized].slice(-100));
        const nextIndex = Math.min(index + 1, 99);
        historyIndexRef.current = nextIndex;
        setHistoryIndex(nextIndex);
    }, []);

    const commitDesign = useCallback((nextOrUpdater) => {
        setDesign((prev) => {
            const next = normalizeDesign(
                typeof nextOrUpdater === 'function' ? nextOrUpdater(prev) : nextOrUpdater,
            );
            form.setData('design', next);
            syncDirty(next);
            pushHistory(next);
            return next;
        });
    }, [form, pushHistory, syncDirty]);

    const handleAssistantDesignApplied = useCallback((nextDesign) => {
        commitDesign(nextDesign);
        setSelectedBlockId((currentId) => {
            if (! currentId) {
                return null;
            }

            return findBlockContext(nextDesign, currentId) ? currentId : null;
        });
    }, [commitDesign]);

    const updateDesignLive = useCallback((updater) => {
        setDesign((prev) => {
            const next = normalizeDesign(typeof updater === 'function' ? updater(prev) : updater);
            form.setData('design', next);
            syncDirty(next);
            return next;
        });
    }, [form, syncDirty]);

    const finalizeLiveEdit = useCallback(() => {
        setDesign((current) => {
            pushHistory(current);
            return current;
        });
    }, [pushHistory]);

    const selectedContext = useMemo(
        () => findBlockContext(design, selectedBlockId),
        [design, selectedBlockId],
    );

    const selectedBlock = selectedContext?.block ?? null;

    const selectedRegionBlocks = useMemo(() => {
        if (!selectedContext) {
            return [];
        }
        return getRegionBlocks(design, selectedContext.region, selectedContext.variant);
    }, [design, selectedContext]);

    const selectedBlockIndex = useMemo(() => {
        if (!selectedBlockId) {
            return -1;
        }
        const context = findBlockContext(design, selectedBlockId);
        if (!context) {
            return -1;
        }
        return getRegionBlocks(design, context.region, context.variant).findIndex((block) => block.id === selectedBlockId);
    }, [design, selectedBlockId]);

    const canMoveUp = selectedBlockIndex > 0;
    const canMoveDown = selectedBlockIndex >= 0 && selectedBlockIndex < selectedRegionBlocks.length - 1;

    const handleMoveBlock = useCallback((offset) => {
        if (!selectedBlockId) {
            return;
        }
        commitDesign((prev) => moveBlockByOffset(prev, selectedBlockId, offset));
    }, [commitDesign, selectedBlockId]);

    const handleUndo = useCallback(() => {
        if (liveEditSessionRef.current) {
            const baseline = liveEditSessionRef.current.baseline;
            setDesign(baseline);
            form.setData('design', baseline);
            syncDirty(baseline);
            liveEditSessionRef.current = null;
            setHasLiveEdit(false);
            return;
        }

        setHistory((hist) => {
            const index = historyIndexRef.current;
            if (index <= 0) {
                return hist;
            }
            const prev = hist[index - 1];
            setDesign(prev);
            form.setData('design', prev);
            syncDirty(prev);
            const nextIndex = index - 1;
            historyIndexRef.current = nextIndex;
            setHistoryIndex(nextIndex);
            return hist;
        });
    }, [form, syncDirty]);

    const handleRedo = useCallback(() => {
        setHistory((hist) => {
            const index = historyIndexRef.current;
            if (index >= hist.length - 1) {
                return hist;
            }
            const next = hist[index + 1];
            setDesign(next);
            form.setData('design', next);
            syncDirty(next);
            const nextIndex = index + 1;
            historyIndexRef.current = nextIndex;
            setHistoryIndex(nextIndex);
            return hist;
        });
    }, [form, syncDirty]);

    useEffect(() => {
        const handler = (event) => {
            const key = event.key.toLowerCase();
            const mod = event.ctrlKey || event.metaKey;

            if (mod && key === 'z' && !event.shiftKey) {
                event.preventDefault();
                handleUndo();
                return;
            }

            if (mod && ((key === 'z' && event.shiftKey) || key === 'y')) {
                event.preventDefault();
                handleRedo();
                return;
            }

            if ((event.key === 'Delete' || event.key === 'Backspace') && selectedBlockId && !event.target.closest('input, textarea, select, [contenteditable="true"], [data-editable-text]')) {
                event.preventDefault();
                commitDesign((prev) => {
                    const context = findBlockContext(prev, selectedBlockId);
                    if (!context) {
                        return prev;
                    }
                    return deleteBlockFromRegion(prev, context.region, context.variant, selectedBlockId);
                });
                setSelectedBlockId(null);
                return;
            }

            if (mod && key === 'd' && selectedBlockId) {
                event.preventDefault();
                handleDuplicateBlock(selectedBlockId);
                return;
            }

            if (event.altKey && selectedBlockId) {
                if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    handleMoveBlock(-1);
                } else if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    handleMoveBlock(1);
                }
            }
        };
        window.addEventListener('keydown', handler);
        return () => window.removeEventListener('keydown', handler);
    }, [commitDesign, design, handleMoveBlock, handleRedo, handleUndo, selectedBlockId]);

    useEffect(() => {
        const handler = (event) => {
            if (dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', handler);
        return () => window.removeEventListener('beforeunload', handler);
    }, [dirty]);

    const updateBlocks = (region, variant, blocks) => {
        commitDesign((prev) => setRegionBlocks(prev, region, variant, blocks));
    };

    const appendBlocks = (region, variant, newBlocks, selectLast = false) => {
        commitDesign((prev) => {
            const existing = getRegionBlocks(prev, region, variant);
            return setRegionBlocks(prev, region, variant, [...existing, ...newBlocks]);
        });
        if (selectLast && newBlocks.length === 1) {
            setSelectedBlockId(newBlocks[0].id);
        }
    };

    const handleActivateRegion = (region, variant) => {
        setActiveRegion(region);
        setActiveVariant(variant ?? defaultVariantForRegion(design, region));
    };

    const handleVariantChange = (region, variant) => {
        setActiveRegion(region);
        setActiveVariant(variant);
    };

    const handleSelectBlock = (block) => {
        const context = findBlockContext(design, block.id);
        if (context) {
            setActiveRegion(context.region);
            setActiveVariant(context.variant);
        }
        setSelectedBlockId(block.id);
        setActiveTableCell(null);
    };

    const handlePasteBlocks = (region, variant, newBlocks) => {
        setActiveRegion(region);
        setActiveVariant(variant);
        appendBlocks(region, variant, newBlocks);
    };

    const handleInsertBlock = (factory) => {
        appendBlocks(activeRegion, activeVariant, [factory()], true);
    };

    const handleInsertPlaceholder = (path) => {
        appendBlocks(activeRegion, activeVariant, [createPlaceholder(path)], true);
    };

    const handleInsertTable = (dataSource) => {
        appendBlocks(activeRegion, activeVariant, [createTable(dataSource)], true);
    };

    const handleBlockChange = (nextBlock) => {
        commitDesign((prev) => {
            const context = findBlockContext(prev, nextBlock.id);
            if (!context) {
                return prev;
            }
            return updateBlockInRegion(prev, context.region, context.variant, nextBlock.id, () => nextBlock);
        });
    };

    const handleBlockDelete = (blockId) => {
        commitDesign((prev) => {
            const context = findBlockContext(prev, blockId);
            if (!context) {
                return prev;
            }
            return deleteBlockFromRegion(prev, context.region, context.variant, blockId);
        });
        setSelectedBlockId(null);
        setActiveTableCell(null);
    };

    const handleDuplicateBlock = (blockId) => {
        const id = blockId ?? selectedBlockId;
        if (!id) {
            return;
        }
        commitDesign((prev) => {
            const context = findBlockContext(prev, id);
            if (!context) {
                return prev;
            }
            const next = duplicateBlockInRegion(prev, id);
            const blocks = getRegionBlocks(next, context.region, context.variant);
            const newBlock = blocks[context.index + 1];
            if (newBlock) {
                setSelectedBlockId(newBlock.id);
            }
            return next;
        });
    };

    const handleInsertAfterBlock = (blockId, factory) => {
        const block = factory();
        commitDesign((prev) => {
            const context = findBlockContext(prev, blockId);
            if (!context) {
                return prev;
            }
            return insertBlockInRegion(prev, context.region, context.variant, block, context.index + 1);
        });
        setSelectedBlockId(block.id);
        setActiveTableCell(null);
    };

    const handleBlockContextMenu = useCallback((event, block, index, region, variant) => {
        setBlockContextMenu({
            x: event.clientX,
            y: event.clientY,
            blockId: block.id,
            index,
            region,
            variant,
        });
    }, []);

    const contextMenuBlockMeta = useMemo(() => {
        if (!blockContextMenu) {
            return { canMoveUp: false, canMoveDown: false };
        }
        const blocks = getRegionBlocks(design, blockContextMenu.region, blockContextMenu.variant);
        const index = blocks.findIndex((b) => b.id === blockContextMenu.blockId);
        return {
            canMoveUp: index > 0,
            canMoveDown: index >= 0 && index < blocks.length - 1,
        };
    }, [blockContextMenu, design]);

    const handleReorderBlock = (blockId, fromRegion, fromVariant, toRegion, toVariant, toIndex, options = {}) => {
        commitDesign((prev) => moveBlockDeep(prev, blockId, {
            region: toRegion,
            variant: toVariant,
            index: toIndex,
            parentId: options.toParentId ?? null,
            columnIndex: options.toColumnIndex ?? null,
        }));
        setActiveRegion(toRegion);
        setActiveVariant(toVariant);
        setSelectedBlockId(blockId);
    };

    const handleResizeTableColumn = (blockId, columnIndex, deltaPct) => {
        updateDesignLive((prev) => {
            const context = findBlockContext(prev, blockId);
            if (!context || context.block.type !== 'table') {
                return prev;
            }
            const nextBlock = resizeTableColumnPair(context.block, columnIndex, deltaPct);
            return updateBlockInRegion(prev, context.region, context.variant, blockId, () => nextBlock);
        });
    };

    const handleBlockResize = (blockId, patchOrFn) => {
        updateDesignLive((prev) => {
            const context = findBlockContext(prev, blockId);
            if (!context) {
                return prev;
            }
            return updateBlockInRegion(prev, context.region, context.variant, blockId, (block) => {
                const patch = typeof patchOrFn === 'function' ? patchOrFn(block) : patchOrFn;
                // Updater pode devolver o bloco completo (ex.: resize de columns).
                if (patch && typeof patch === 'object' && patch.type && patch.id) {
                    return patch;
                }
                return { ...block, ...patch };
            });
        });
    };

    const handleMarginChange = useCallback((patch) => {
        updateDesignLive((prev) => ({
            ...prev,
            page: {
                ...prev.page,
                margin: { ...prev.page.margin, ...patch },
            },
        }));
    }, [updateDesignLive]);

    const handleMarginChangeEnd = useCallback(() => {
        finalizeLiveEdit();
    }, [finalizeLiveEdit]);

    const handleBandResize = useCallback((region, deltaMm, _contentMinMm, bounds) => {
        updateDesignLive((prev) => {
            const key = region === 'header' ? 'headerDistanceMm' : 'footerDistanceMm';
            const otherDistanceMm = region === 'header' ? bounds.footerHeightMm : bounds.headerHeightMm;
            // Orçamento: as distâncias (espaçamentos) + corpo mínimo ≤ área útil.
            const pageBudgetMm = bounds.contentHeightMm - otherDistanceMm - bounds.minBodyMm;
            const maxMm = Math.max(0, pageBudgetMm);
            const minMm = 0;
            const current = Math.max(0, Number(prev.page[key] ?? 12.5));
            const next = Math.round(Math.max(minMm, Math.min(maxMm, current + deltaMm)) * 2) / 2;

            if (next === Number(prev.page[key] ?? 12.5)) {
                return prev;
            }

            return {
                ...prev,
                page: {
                    ...prev.page,
                    [key]: next,
                },
            };
        });
    }, [updateDesignLive]);

    const handleBandResizeEnd = useCallback(() => {
        finalizeLiveEdit();
    }, [finalizeLiveEdit]);

    const handleBlockContentChange = (blockId, patch, mode = 'commit') => {
        const updater = (prev) => {
            const context = findBlockContext(prev, blockId);
            if (!context) {
                return prev;
            }
            return updateBlockInRegion(prev, context.region, context.variant, blockId, (block) => ({
                ...block,
                ...patch,
            }));
        };

        if (mode === 'live') {
            updateDesignLive((prev) => {
                if (liveEditSessionRef.current?.blockId !== blockId) {
                    liveEditSessionRef.current = { blockId, baseline: prev };
                    setHasLiveEdit(true);
                }
                return updater(prev);
            });
        } else {
            setDesign((prev) => {
                const next = normalizeDesign(updater(prev));
                form.setData('design', next);
                syncDirty(next);
                if (liveEditSessionRef.current?.blockId === blockId) {
                    pushHistory(next);
                    liveEditSessionRef.current = null;
                    setHasLiveEdit(false);
                }
                return next;
            });
        }
    };

    const save = () => {
        const payload = normalizeDesign(design);
        form.setData('design', payload);
        form.put(route('settings.print-layouts.design.update', layout.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                savedDesignRef.current = payload;
                setDesign(payload);
                syncDirty(payload);
                if (onClose) {
                    reloadModalProps({ _modal: 'studio', _record: layout.id });
                }
            },
        });
    };

    const restorePreset = () => {
        router.post(route('settings.print-layouts.restore-preset', layout.id), {}, {
            preserveScroll: true,
            onSuccess: () => {
                if (onClose) {
                    reloadModalProps({ _modal: 'studio', _record: layout.id });
                    return;
                }

                router.reload({ only: ['layout'] });
            },
        });
    };

    const toolbarSelection = getToolbarSelection(selectedBlock, activeTableCell);
    const canFormatText = Boolean(
        selectedBlock?.type === 'paragraph'
        || selectedBlock?.type === 'list'
        || (selectedBlock?.type === 'table' && activeTableCell),
    );

    const activeZoneLabel = activeRegion === 'header'
        ? 'cabeçalho'
        : activeRegion === 'footer'
            ? 'rodapé'
            : 'corpo';

    return (
        <>
            {! onClose && <Head title={`Designer — ${layout.name}`} />}
            <div className="flex h-full min-h-0 flex-1 flex-col overflow-hidden bg-gray-100 dark:bg-gray-950">
                <header className="flex shrink-0 items-center justify-between border-b border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                    <div>
                        <h1 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{layout.name}</h1>
                        <p className="text-xs text-gray-500">
                            {documentTypeLabel ?? layout.document_type} · {dirty ? 'Alterações não salvas' : 'Salvo'}
                            {' · '}
                            Editando: <span className="font-medium text-indigo-600">{activeZoneLabel}</span>
                            {' · '}
                            <span className="text-gray-400">botão direito · Alt+↑↓ mover · ⋮⋮ arrastar · Del excluir · Ctrl+D duplicar</span>
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <SecondaryButton type="button" icon="gear" onClick={() => setPageSetupOpen(true)}>Layout</SecondaryButton>
                        <SecondaryButton type="button" icon="rotate-left" onClick={restorePreset}>Restaurar padrão</SecondaryButton>
                        <SecondaryButton type="button" icon="eye" onClick={() => openPrintPreview(previewUrl, `Pré-visualizar — ${layout.name}`, { zIndex: STUDIO_PRINT_PREVIEW_Z_INDEX })}>Pré-visualizar</SecondaryButton>
                        <SecondaryButton type="button" icon="file-pdf" onClick={() => openPrintPreview(pdfPreviewUrl, `PDF — ${layout.name}`, { zIndex: STUDIO_PRINT_PREVIEW_Z_INDEX })}>Baixar PDF</SecondaryButton>
                        <PrimaryButton type="button" icon="floppy-disk" onClick={save} disabled={form.processing}>Salvar</PrimaryButton>
                        {onClose && (
                            <SecondaryButton type="button" icon="xmark" onClick={onClose}>
                                Fechar
                            </SecondaryButton>
                        )}
                    </div>
                </header>

                <PrintFormatToolbar
                    selection={toolbarSelection}
                    canFormat={canFormatText}
                    canUndo={historyIndex > 0 || hasLiveEdit}
                    canRedo={historyIndex < history.length - 1}
                    zoom={zoom}
                    showGrid={showGrid}
                    showMargins={showMargins}
                    onUndo={handleUndo}
                    onRedo={handleRedo}
                    onZoomChange={setZoom}
                    onToggleGrid={() => setShowGrid((v) => !v)}
                    onToggleMargins={() => setShowMargins((v) => !v)}
                    onApply={(patch) => {
                        if (!selectedBlock) {
                            return;
                        }
                        if (selectedBlock.type === 'table' && activeTableCell) {
                            handleBlockChange(applyToolbarPatchToTable(selectedBlock, activeTableCell, patch));
                            return;
                        }
                        if (patch.align && (selectedBlock.type === 'paragraph' || selectedBlock.type === 'list')) {
                            handleBlockChange({ ...selectedBlock, align: patch.align });
                            return;
                        }
                        if (patch.lineHeight !== undefined && (selectedBlock.type === 'paragraph' || selectedBlock.type === 'list')) {
                            handleBlockChange({ ...selectedBlock, lineHeight: patch.lineHeight });
                            return;
                        }
                        if (selectedBlock.type === 'paragraph' || selectedBlock.type === 'list') {
                            handleBlockChange(applyRunPatchToBlock(selectedBlock, patch));
                        }
                    }}
                />

                <div className="flex min-h-0 flex-1 overflow-hidden">
                    <PrintLayoutElementPalette
                        documentTypeLabel={documentTypeLabel ?? layout.document_type}
                        fieldCatalog={fieldCatalog}
                        tableSources={tableSources}
                        onInsertPlaceholder={handleInsertPlaceholder}
                        onInsertTable={handleInsertTable}
                        onInsertBlock={handleInsertBlock}
                    />

                    <PrintDocumentSurface
                        design={design}
                        activeRegion={activeRegion}
                        activeVariant={activeVariant}
                        onActivateRegion={handleActivateRegion}
                        onVariantChange={handleVariantChange}
                        selectedBlockId={selectedBlockId}
                        onSelectBlock={handleSelectBlock}
                        onPasteBlocks={handlePasteBlocks}
                        onReorderBlock={handleReorderBlock}
                        onResizeTableColumn={handleResizeTableColumn}
                        onResizeTableColumnEnd={finalizeLiveEdit}
                        onBlockResize={handleBlockResize}
                        onBlockResizeEnd={finalizeLiveEdit}
                        onBlockContentChange={handleBlockContentChange}
                        activeTableCell={activeTableCell}
                        onActiveTableCellChange={setActiveTableCell}
                        onBlockContextMenu={handleBlockContextMenu}
                        zoom={zoom}
                        showGrid={showGrid}
                        showMargins={showMargins}
                        onMarginChange={showMargins ? handleMarginChange : undefined}
                        onMarginChangeEnd={handleMarginChangeEnd}
                        onBandResize={handleBandResize}
                        onBandResizeEnd={handleBandResizeEnd}
                    />

                    <PrintLayoutElementInspector
                        block={selectedBlock}
                        activeTableCell={activeTableCell}
                        onSelectTableCell={setActiveTableCell}
                        tableFieldCatalog={tableFieldCatalog}
                        canMoveUp={canMoveUp}
                        canMoveDown={canMoveDown}
                        onMoveUp={() => handleMoveBlock(-1)}
                        onMoveDown={() => handleMoveBlock(1)}
                        onChange={handleBlockChange}
                        onDelete={handleBlockDelete}
                        onDuplicate={handleDuplicateBlock}
                    />
                </div>
            </div>

            <PrintPageSetupDialog
                show={pageSetupOpen}
                design={design}
                onClose={() => setPageSetupOpen(false)}
                onSave={commitDesign}
            />

            <PrintBlockContextMenu
                menu={blockContextMenu}
                canMoveUp={contextMenuBlockMeta.canMoveUp}
                canMoveDown={contextMenuBlockMeta.canMoveDown}
                onClose={() => setBlockContextMenu(null)}
                onDuplicate={() => blockContextMenu && handleDuplicateBlock(blockContextMenu.blockId)}
                onDelete={() => blockContextMenu && handleBlockDelete(blockContextMenu.blockId)}
                onMoveUp={() => handleMoveBlock(-1)}
                onMoveDown={() => handleMoveBlock(1)}
                onInsertTable={() => blockContextMenu && handleInsertAfterBlock(blockContextMenu.blockId, () => createTable('items'))}
                onInsertPageBreak={() => blockContextMenu && handleInsertAfterBlock(blockContextMenu.blockId, createPageBreak)}
            />

            <PrintLayoutStudioAssistant
                layoutId={layout.id}
                getDesign={getAssistantDesign}
                getSelection={getAssistantSelection}
                onDesignApplied={handleAssistantDesignApplied}
            />
        </>
    );
}
