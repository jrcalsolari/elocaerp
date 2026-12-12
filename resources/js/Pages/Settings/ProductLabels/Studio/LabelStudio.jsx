import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { absoluteRoute, STUDIO_PRINT_PREVIEW_Z_INDEX, usePrintPreview } from '@/Components/PrintPreviewModal';
import ProductLabelStudioAssistant from '@/Components/Ai/ProductLabelStudioAssistant';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import LabelCanvas, { LabelSheetPreview } from '@/Pages/Settings/ProductLabels/Studio/LabelCanvas';
import LabelElementInspector from '@/Pages/Settings/ProductLabels/Studio/LabelElementInspector';
import LabelElementPalette from '@/Pages/Settings/ProductLabels/Studio/LabelElementPalette';
import {
    clampElement,
    createElement,
    normalizeDesign,
} from '@/Pages/Settings/ProductLabels/labelDesignUtils';
import { Head, router, useForm } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';

export default function LabelStudio({ label, onClose = null, initialShowSheet = false }) {
    const [design, setDesign] = useState(() => normalizeDesign(label.design));
    const [selectedId, setSelectedId] = useState(null);
    const [showSheet, setShowSheet] = useState(() => Boolean(initialShowSheet) || Number(label.columns) > 1);
    const { open: openPrintPreview } = usePrintPreview();

    const htmlPreviewUrl = absoluteRoute('settings.product-labels.preview', label.id);
    const pdfPreviewUrl = `${htmlPreviewUrl}?format=pdf`;

    const form = useForm({ design });

    const selectedElement = useMemo(
        () => design.elements.find((element) => element.id === selectedId) ?? null,
        [design.elements, selectedId],
    );

    const commitDesign = useCallback((next) => {
        const normalized = normalizeDesign(next);
        setDesign(normalized);
        form.setData('design', normalized);
    }, [form]);

    const updateElements = useCallback((elements) => {
        commitDesign({ ...design, elements });
    }, [commitDesign, design]);

    const handleAdd = (type, options = {}) => {
        const element = clampElement(
            createElement(type, Number(label.label_width_mm), Number(label.label_height_mm), options),
            Number(label.label_width_mm),
            Number(label.label_height_mm),
        );
        updateElements([...design.elements, element]);
        setSelectedId(element.id);
    };

    const handleChangeElement = (nextElement) => {
        updateElements(design.elements.map((element) => (
            element.id === nextElement.id
                ? clampElement(nextElement, Number(label.label_width_mm), Number(label.label_height_mm))
                : element
        )));
    };

    const handleDelete = (id) => {
        updateElements(design.elements.filter((element) => element.id !== id));
        if (selectedId === id) {
            setSelectedId(null);
        }
    };

    const handleDuplicate = (element) => {
        const copy = {
            ...element,
            id: `${element.type}-${crypto.randomUUID().slice(0, 8)}`,
            x: element.x + 2,
            y: element.y + 2,
        };
        updateElements([...design.elements, clampElement(copy, Number(label.label_width_mm), Number(label.label_height_mm))]);
        setSelectedId(copy.id);
    };

    const save = () => {
        form.put(route('settings.product-labels.design.update', label.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setDesign(normalizeDesign(form.data.design));
                if (onClose) {
                    reloadModalProps({ _modal: 'studio', _record: label.id });
                }
            },
        });
    };

    return (
        <>
            {! onClose && <Head title={`Designer — ${label.name}`} />}

            <div className={`relative flex min-h-0 flex-col bg-gray-100 dark:bg-gray-950 ${onClose ? 'h-full flex-1 overflow-hidden' : 'h-screen'}`}>
                <header className="flex shrink-0 items-center justify-between border-b border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
                    <div>
                        <p className="text-xs uppercase tracking-wide text-gray-500">Studio de etiquetas</p>
                        <h1 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{label.name}</h1>
                        <p className="text-sm text-gray-500">{label.columns}×{label.rows} — {label.label_width_mm}×{label.label_height_mm} mm</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <SecondaryButton type="button" onClick={() => setShowSheet((value) => !value)}>
                            {showSheet ? 'Ocultar folha' : 'Ver folha'}
                        </SecondaryButton>
                        <SecondaryButton type="button" icon="eye" onClick={() => openPrintPreview(htmlPreviewUrl, `Pré-visualização — ${label.name}`, { zIndex: STUDIO_PRINT_PREVIEW_Z_INDEX })}>
                            Pré-visualizar
                        </SecondaryButton>
                        <SecondaryButton type="button" icon="file-pdf" onClick={() => openPrintPreview(pdfPreviewUrl, `PDF — ${label.name}`, { zIndex: STUDIO_PRINT_PREVIEW_Z_INDEX })}>
                            PDF
                        </SecondaryButton>
                        <PrimaryButton type="button" icon="floppy-disk" disabled={form.processing} onClick={save}>
                            Salvar layout
                        </PrimaryButton>
                        {onClose ? (
                            <SecondaryButton type="button" icon="xmark" onClick={onClose}>
                                Fechar
                            </SecondaryButton>
                        ) : (
                            <SecondaryButton type="button" onClick={() => router.visit(route('settings.product-labels.index'))}>
                                Voltar
                            </SecondaryButton>
                        )}
                    </div>
                </header>

                <div className="flex min-h-0 flex-1">
                    <aside className="w-64 shrink-0 overflow-y-auto border-r border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <LabelElementPalette onAdd={handleAdd} />
                    </aside>

                    <main className="flex min-h-0 min-w-0 flex-1 flex-col">
                        {showSheet ? (
                            <LabelSheetPreview label={label} design={design} showSheet />
                        ) : (
                            <LabelCanvas
                                label={label}
                                design={design}
                                selectedId={selectedId}
                                onSelect={setSelectedId}
                                onChangeElements={updateElements}
                            />
                        )}
                    </main>

                    <aside className="w-80 shrink-0 overflow-y-auto border-l border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <LabelElementInspector
                            element={selectedElement}
                            onChange={handleChangeElement}
                            onDelete={handleDelete}
                            onDuplicate={handleDuplicate}
                        />
                    </aside>
                </div>

                <ProductLabelStudioAssistant
                    labelId={label.id}
                    getDesign={() => design}
                    onDesignApplied={commitDesign}
                    onReloadStudio={onClose
                        ? () => reloadModalProps({ _modal: 'studio', _record: label.id })
                        : undefined}
                />
            </div>
        </>
    );
}
