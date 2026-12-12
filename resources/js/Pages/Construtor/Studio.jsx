import AppShell from '@/Layouts/AppShell';
import ChatPanel from '@/Components/Construtor/ChatPanel';
import ConstrutorPageLoader from '@/Components/Construtor/ConstrutorPageLoader';
import PlanMockup from '@/Components/Construtor/PlanMockup';
import PublishDialog from '@/Components/Construtor/PublishDialog';
import VersionHistoryPanel from '@/Components/Construtor/VersionHistoryPanel';
import { DevicePreviewFrame, DevicePreviewToolbar } from '@/Components/Construtor/DevicePreview';
import { useConfirm } from '@/Components/ConfirmDialog';
import Icon from '@/Components/Icon';
import TextInput from '@/Components/TextInput';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { fetchVersions, reportPreviewError, restoreVersion } from '@/utils/construtorApi';
import { getFieldError } from '@/utils/formErrors';
import { Head, router, useForm } from '@inertiajs/react';
import { useWorkspaceTabScope } from '@/contexts/WorkspaceTabScopeContext';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

/** Acima da AppTopBar (z-60) e do shell do Studio no FullscreenModal (220); abaixo do ConfirmDialog (300). */
const PREVIEW_MAXIMIZED_Z_INDEX = 230;

const ICON_BUTTON_BASE = 'inline-flex h-9 items-center justify-center gap-2 rounded-lg text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-40 dark:focus-visible:ring-offset-gray-900';

/** Botão da barra do Studio: ícone sempre, rótulo a partir de telas largas (o title vira dica). */
function ToolbarButton({ icon, label, shortcut = null, onClick, disabled = false, variant = 'ghost', showLabel = true, className = '' }) {
    const variants = {
        ghost: 'px-2.5 text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-white',
        outline: 'border border-gray-200 bg-white px-3 text-gray-700 shadow-sm hover:border-gray-300 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800',
        primary: 'bg-gradient-to-r from-indigo-600 to-violet-600 px-4 text-white shadow-sm shadow-indigo-500/30 hover:from-indigo-500 hover:to-violet-500',
    };
    const tooltip = shortcut ? `${label} (${shortcut})` : label;

    return (
        <button type="button" onClick={onClick} disabled={disabled} title={tooltip} aria-label={label} className={`${ICON_BUTTON_BASE} ${variants[variant]} ${className}`}>
            <Icon name={icon} className="shrink-0 text-[13px]" />
            {showLabel && <span className="hidden xl:inline">{label}</span>}
        </button>
    );
}

function StatusChip({ tone, icon, children }) {
    const tones = {
        success: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/20',
        warning: 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/20',
        neutral: 'bg-gray-100 text-gray-600 ring-gray-500/20 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-400/20',
        info: 'bg-indigo-50 text-indigo-700 ring-indigo-600/20 dark:bg-indigo-500/10 dark:text-indigo-300 dark:ring-indigo-400/20',
    };

    return (
        <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset ${tones[tone]}`}>
            {icon && <Icon name={icon} className="text-[9px]" />}
            {children}
        </span>
    );
}

/** Ações raras ou destrutivas ficam num menu, longe dos botões do dia a dia. */
function MoreActionsMenu({ items }) {
    const [open, setOpen] = useState(false);
    const rootRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const close = (event) => {
            if (event.type === 'keydown' ? event.key === 'Escape' : !rootRef.current?.contains(event.target)) {
                event.stopPropagation();
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close, true);

        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close, true);
        };
    }, [open]);

    return (
        <div ref={rootRef} className="relative">
            <ToolbarButton icon="ellipsis-vertical" label="Mais ações" showLabel={false} onClick={() => setOpen((value) => !value)} className="w-9 px-0" />
            {open && (
                <div role="menu" className="absolute right-0 top-full z-30 mt-1.5 w-56 overflow-hidden rounded-xl border border-gray-200 bg-white p-1 shadow-xl ring-1 ring-black/5 dark:border-gray-700 dark:bg-gray-900">
                    {items.map((item) => (
                        <button
                            key={item.label}
                            type="button"
                            role="menuitem"
                            disabled={item.disabled}
                            onClick={() => {
                                setOpen(false);
                                item.onClick();
                            }}
                            className={`${item.mobileOnly ? 'sm:hidden' : ''} flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm transition disabled:cursor-not-allowed disabled:opacity-40 ${
                                item.danger
                                    ? 'text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10'
                                    : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800'
                            }`}
                        >
                            <Icon name={item.icon} className="w-4 text-center" />
                            {item.label}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

function EditablePageTitle({ pageId, value, savedValue, error, onChange, onSave }) {
    const [editing, setEditing] = useState(false);
    const inputRef = useRef(null);

    useEffect(() => {
        if (!editing) {
            return;
        }

        inputRef.current?.focus();
        inputRef.current?.select();
    }, [editing]);

    useEffect(() => {
        setEditing(false);
    }, [pageId, savedValue]);

    const finishEditing = () => {
        setEditing(false);
    };

    const cancelEditing = () => {
        onChange(savedValue);
        finishEditing();
    };

    if (editing) {
        return (
            <TextInput
                ref={inputRef}
                id={`construtor-page-name-${pageId}`}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                onBlur={() => {
                    if (!value.trim()) {
                        onChange(savedValue);
                    }
                    finishEditing();
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        if (value.trim()) {
                            onSave();
                            finishEditing();
                            return;
                        }

                        cancelEditing();
                    }

                    if (event.key === 'Escape') {
                        event.preventDefault();
                        cancelEditing();
                    }
                }}
                placeholder="Nome da tela"
                hasError={Boolean(error)}
                className="block w-full max-w-xl border-gray-200 bg-white px-2 py-1 text-base font-semibold text-gray-900 shadow-none focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
            />
        );
    }

    return (
        <button
            type="button"
            onClick={() => setEditing(true)}
            className="group -ml-1 flex max-w-xl items-center gap-1.5 rounded-md px-1 text-left transition hover:bg-gray-100 dark:hover:bg-gray-800/60"
            title="Clique para renomear"
        >
            <h1 className="truncate py-0.5 text-base font-semibold tracking-tight text-gray-900 group-hover:text-indigo-600 dark:text-gray-100 dark:group-hover:text-indigo-300">
                {value.trim() || 'Sem nome'}
            </h1>
            <Icon name="pen" className="shrink-0 text-[11px] text-gray-400 opacity-0 transition group-hover:opacity-100" />
        </button>
    );
}

/**
 * Descreve o elemento clicado no preview para o agente localizar no código (texto, tag, rótulo).
 */
function describeElement(target, root) {
    let element = target;

    while (element && element !== root && !(element.innerText ?? '').trim() && element.parentElement) {
        element = element.parentElement;
    }

    const text = (element?.innerText ?? '').trim().replace(/\s+/g, ' ').slice(0, 160);
    const labelled = element?.closest?.('[aria-label],[title]');
    let section = null;

    for (let ancestor = element?.parentElement; ancestor && ancestor !== root && !section; ancestor = ancestor.parentElement) {
        const heading = ancestor.querySelector('h1,h2,h3,h4');
        const headingText = heading?.innerText?.trim();

        if (headingText && headingText !== text) {
            section = headingText.slice(0, 160);
        }
    }

    return {
        tag: element?.tagName?.toLowerCase() ?? 'div',
        text: text || labelled?.getAttribute('aria-label') || labelled?.getAttribute('title') || '',
        component: element?.getAttribute?.('data-component') ?? null,
        section,
    };
}

function SelectableArea({ active, onSelect, children }) {
    const rootRef = useRef(null);
    const hoveredRef = useRef(null);

    const clearHover = () => {
        if (hoveredRef.current) {
            hoveredRef.current.style.outline = hoveredRef.current.dataset.prevOutline ?? '';
            hoveredRef.current = null;
        }
    };

    useEffect(() => {
        if (!active) {
            clearHover();
        }
    }, [active]);

    return (
        <div
            ref={rootRef}
            className={active ? 'cursor-crosshair' : ''}
            onMouseOverCapture={(event) => {
                if (!active || event.target === rootRef.current) {
                    return;
                }

                clearHover();
                hoveredRef.current = event.target;
                event.target.dataset.prevOutline = event.target.style.outline;
                event.target.style.outline = '2px solid rgb(99 102 241)';
            }}
            onClickCapture={(event) => {
                if (!active) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();
                clearHover();
                onSelect(describeElement(event.target, rootRef.current));
            }}
        >
            {children}
        </div>
    );
}

const PREVIEW_CANVAS_STYLE = {
    backgroundImage: 'radial-gradient(circle, rgb(148 163 184 / 0.35) 1px, transparent 1px)',
    backgroundSize: '18px 18px',
};

function PreviewPanel({ page, schema, runtimeContext, device, onDeviceChange, onMaximize, plan, showPlan, onTogglePlan, selecting, onToggleSelecting, onSelect, onPreviewError, fixing }) {
    const hasFiles = (page.files?.length ?? 0) > 0;
    const planVisible = Boolean(plan) && (showPlan || !hasFiles);

    return (
        <div className="flex h-full min-h-0 flex-col overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div className="flex shrink-0 items-center justify-between gap-3 border-b border-gray-200/80 bg-white/90 px-3 py-2 backdrop-blur dark:border-gray-800 dark:bg-gray-900/90">
                <div className="flex min-w-0 items-center gap-3">
                    <div className="hidden items-center gap-1.5 sm:flex" aria-hidden>
                        <span className="h-2.5 w-2.5 rounded-full bg-red-400/80" />
                        <span className="h-2.5 w-2.5 rounded-full bg-amber-400/80" />
                        <span className="h-2.5 w-2.5 rounded-full bg-emerald-400/80" />
                    </div>
                    {planVisible ? (
                        <StatusChip tone="info" icon="wand-magic-sparkles">Prévia do plano</StatusChip>
                    ) : fixing ? (
                        <StatusChip tone="warning" icon="screwdriver-wrench">Corrigindo a tela…</StatusChip>
                    ) : (
                        <span className="inline-flex items-center gap-1.5 text-xs font-medium text-gray-600 dark:text-gray-300">
                            <span className="relative flex h-2 w-2">
                                <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60" />
                                <span className="relative inline-flex h-2 w-2 rounded-full bg-emerald-500" />
                            </span>
                            Preview ao vivo
                        </span>
                    )}
                </div>
                <div className="flex items-center gap-1.5">
                    {plan && hasFiles && (
                        <ToolbarButton
                            icon={planVisible ? 'display' : 'wand-magic-sparkles'}
                            label={planVisible ? 'Ver tela atual' : 'Ver prévia do plano'}
                            onClick={onTogglePlan}
                        />
                    )}
                    {hasFiles && !planVisible && (
                        <button
                            type="button"
                            onClick={onToggleSelecting}
                            aria-pressed={selecting}
                            className={`${ICON_BUTTON_BASE} px-2.5 ${selecting
                                ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-500/30 hover:bg-indigo-500'
                                : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800'}`}
                            title="Clique num elemento do preview para pedir um ajuste só nele"
                        >
                            <Icon name="arrow-pointer" className="text-[13px]" />
                            <span className="hidden xl:inline">{selecting ? 'Clique no elemento' : 'Selecionar elemento'}</span>
                        </button>
                    )}
                    <span className="mx-1 hidden h-5 w-px bg-gray-200 dark:bg-gray-700 sm:block" aria-hidden />
                    <DevicePreviewToolbar value={device} onChange={onDeviceChange} />
                    <ToolbarButton icon="expand" label="Tela cheia" showLabel={false} onClick={onMaximize} className="w-9 px-0" />
                </div>
            </div>
            {selecting && (
                <div className="flex shrink-0 items-center gap-2 border-b border-indigo-100 bg-indigo-50 px-4 py-1.5 text-xs text-indigo-800 dark:border-indigo-900 dark:bg-indigo-950/50 dark:text-indigo-200">
                    <Icon name="circle-info" />
                    Passe o mouse e clique no elemento que quer ajustar. A conversa vai focar nele.
                    <button type="button" onClick={onToggleSelecting} className="ml-auto font-medium hover:underline">
                        Cancelar
                    </button>
                </div>
            )}
            <div className="flex min-h-0 flex-1 flex-col overflow-hidden bg-gray-50 p-4 dark:bg-gray-950" style={PREVIEW_CANVAS_STYLE}>
                <DevicePreviewFrame device={device} className="min-h-0 flex-1">
                    <div
                        className={`min-h-0 flex-1 overflow-x-hidden overflow-y-auto p-4 ${device === 'desktop' ? 'rounded-xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900' : ''}`}
                        data-construtor-preview-scroll
                    >
                        {planVisible ? (
                            <PlanMockup plan={plan} />
                        ) : (
                            <SelectableArea active={selecting} onSelect={onSelect}>
                                <ConstrutorPageLoader page={{ ...page, schema }} runtimeContext={runtimeContext} device={device} onError={onPreviewError} fixing={fixing} />
                            </SelectableArea>
                        )}
                    </div>
                </DevicePreviewFrame>
            </div>
        </div>
    );
}

function PreviewMaximizedOverlay({ pageName, page, schema, runtimeContext, device, onDeviceChange, onClose }) {
    const { isActive: tabIsActive } = useWorkspaceTabScope();
    const visible = tabIsActive !== false;

    useEffect(() => {
        if (!visible) {
            onClose();
        }
    }, [visible, onClose]);

    useEffect(() => {
        if (!visible) {
            return undefined;
        }

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [onClose, visible]);

    useEffect(() => {
        if (!visible) {
            return undefined;
        }

        const previous = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.body.style.overflow = previous;
        };
    }, [visible]);

    if (!visible) {
        return null;
    }

    return createPortal(
        <div
            className="fixed inset-0 flex flex-col bg-gray-100 dark:bg-gray-950"
            style={{ zIndex: PREVIEW_MAXIMIZED_Z_INDEX }}
            role="dialog"
            aria-modal="true"
            aria-label="Visualização ampliada do preview"
        >
            <div className="flex items-center justify-between gap-4 border-b border-gray-200 bg-white/90 px-5 py-3 backdrop-blur dark:border-gray-800 dark:bg-gray-900/90">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm shadow-indigo-500/30">
                        <Icon name="expand" className="text-sm" />
                    </span>
                    <div className="min-w-0">
                        <p className="text-[11px] font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Tela cheia</p>
                        <h2 className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{pageName}</h2>
                    </div>
                </div>
                <div className="flex items-center gap-2">
                    <DevicePreviewToolbar value={device} onChange={onDeviceChange} />
                    <ToolbarButton icon="compress" label="Sair da tela cheia" shortcut="Esc" variant="outline" onClick={onClose} />
                </div>
            </div>
            <div className="flex min-h-0 flex-1 flex-col overflow-hidden p-6" style={PREVIEW_CANVAS_STYLE}>
                <DevicePreviewFrame device={device} className="mx-auto min-h-0 flex-1">
                    <div
                        className={`min-h-0 flex-1 overflow-x-hidden overflow-y-auto bg-white p-6 dark:bg-gray-900 ${
                            device === 'desktop'
                                ? 'mx-auto w-full max-w-7xl rounded-lg border border-gray-200 shadow-sm dark:border-gray-700'
                                : ''
                        }`}
                        data-construtor-preview-scroll
                    >
                        <ConstrutorPageLoader page={{ ...page, schema }} runtimeContext={runtimeContext} device={device} />
                    </div>
                </DevicePreviewFrame>
            </div>
        </div>,
        document.body,
    );
}

export function ConstrutorStudio({ page, messages, versions, suggestions, menuSections, onClose = null }) {
    const [schema, setSchema] = useState(page.schema);
    const [pageMeta, setPageMeta] = useState({
        render_mode: page.render_mode ?? 'schema',
        files: page.files ?? [],
    });
    const [history, setHistory] = useState([page.schema]);
    const [historyIndex, setHistoryIndex] = useState(0);
    const [publishOpen, setPublishOpen] = useState(false);
    const [previewMaximized, setPreviewMaximized] = useState(false);
    const [previewDevice, setPreviewDevice] = useState('desktop');
    const [versionList, setVersionList] = useState(versions ?? []);
    const [versionsOpen, setVersionsOpen] = useState(false);
    const [versionCursor, setVersionCursor] = useState(null);
    const [restoreError, setRestoreError] = useState(null);
    const [pendingPlan, setPendingPlan] = useState(null);
    const [showPlan, setShowPlan] = useState(true);
    const [selecting, setSelecting] = useState(false);
    const [selectedElement, setSelectedElement] = useState(null);
    const [externalPrompt, setExternalPrompt] = useState(null);
    const [fixing, setFixing] = useState(false);
    const autoFixedRef = useRef(new Set());
    const autoFixCountRef = useRef(0);
    const confirm = useConfirm();
    const isCodegen = pageMeta.render_mode === 'codegen';
    const fileSignature = (pageMeta.files ?? []).map((file) => `${file.path}:${file.hash ?? ''}`).join('|');
    const hasUnpublishedChanges = isCodegen
        && page.status === 'published'
        && typeof page.published_signature === 'string'
        && (pageMeta.files ?? []).map((file) => `${file.path}:${file.hash ?? ''}`).sort().join('|') !== page.published_signature;

    const refreshVersions = useCallback(() => {
        fetchVersions(page.id).then(setVersionList).catch(() => {});
    }, [page.id]);

    const applyFiles = useCallback((result) => {
        setPageMeta((current) => ({
            render_mode: result.render_mode ?? current.render_mode,
            files: Array.isArray(result.files) && result.files.length > 0
                ? result.files.map((file) => ({ path: file.path, hash: file.hash ?? '' }))
                : current.files,
        }));
    }, []);

    /**
     * Estados distintos da tela, do mais novo ao mais antigo. Versões que repetem o mesmo conteúdo
     * (restauração, publicação, salvar) não viram passos de desfazer/refazer.
     */
    const timeline = versionList.filter((version, index) => (
        !/^Restauração da versão/.test(String(version.prompt ?? ''))
        && (index === versionList.length - 1 || version.files_hash !== versionList[index + 1]?.files_hash)
    ));
    const cursorIndex = versionCursor ? Math.max(0, timeline.findIndex((version) => version.id === versionCursor)) : 0;

    const restoreTo = useCallback(async (version) => {
        setRestoreError(null);

        try {
            const result = await restoreVersion(page.id, version.id);
            applyFiles(result);

            if (Array.isArray(result.versions)) {
                setVersionList(result.versions);
            }

            setVersionCursor(version.id);
            setVersionsOpen(false);
        } catch (error) {
            setRestoreError(error?.response?.data?.message ?? 'Não consegui restaurar essa versão agora.');
        }
    }, [applyFiles, page.id]);

    const handlePlanChange = useCallback((plan) => {
        setPendingPlan(plan);
        setShowPlan(true);
    }, []);

    /** Erro no preview: registra para o agente e pede a correção sozinho, uma vez por versão. */
    const handlePreviewError = useCallback((error) => {
        reportPreviewError(page.id, error);

        if (!['runtime', 'compile'].includes(error.kind) || autoFixedRef.current.has(fileSignature) || autoFixCountRef.current >= 2) {
            return;
        }

        autoFixedRef.current.add(fileSignature);
        autoFixCountRef.current += 1;
        setFixing(true);
        setExternalPrompt({
            id: `fix-${Date.now()}`,
            text: `A tela quebrou no preview com este erro: "${String(error.message).slice(0, 300)}". Corrija a causa.`,
            options: { external: true },
        });
    }, [fileSignature, page.id]);

    const saveForm = useForm({
        name: page.name,
        description: page.description ?? '',
        prompt: '',
    });

    useEffect(() => {
        saveForm.setData((current) => ({
            ...current,
            name: page.name,
            description: page.description ?? '',
        }));
        saveForm.clearErrors();
    }, [page.id, page.name, page.description]);

    const submitSave = useCallback(() => {
        saveForm.post(route('construtor.studio.save', page.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                if (onClose) {
                    reloadModalProps({ _modal: 'studio', _record: page.id }, ['modalProps', 'pages']);
                }
            },
        });
    }, [onClose, page.id, saveForm]);

    const handleNameChange = useCallback(
        (value) => {
            saveForm.setData('name', value);
            setSchema((current) => (current ? { ...current, name: value } : current));
        },
        [saveForm],
    );

    const nameDirty = saveForm.data.name.trim() !== page.name.trim();

    const confirmDelete = useCallback(async () => {
        const accepted = await confirm({
            title: 'Excluir tela?',
            message: 'Esta ação não pode ser desfeita.',
            confirmLabel: 'Excluir',
        });

        if (!accepted) {
            return;
        }

        router.delete(route('construtor.pages.destroy', page.id));
    }, [confirm, page.id]);

    const applySchema = (nextSchema) => {
        setSchema(nextSchema);
        setHistory((current) => {
            const trimmed = current.slice(0, historyIndex + 1);
            return [...trimmed, nextSchema];
        });
        setHistoryIndex((index) => index + 1);
    };

    const undo = () => {
        if (isCodegen) {
            const target = timeline[cursorIndex + 1];

            if (target) {
                restoreTo(target);
            }

            return;
        }

        if (historyIndex <= 0) {
            return;
        }

        const nextIndex = historyIndex - 1;
        setHistoryIndex(nextIndex);
        setSchema(history[nextIndex]);
    };

    const redo = () => {
        if (isCodegen) {
            const target = timeline[cursorIndex - 1];

            if (target) {
                restoreTo(target);
            }

            return;
        }

        if (historyIndex >= history.length - 1) {
            return;
        }

        const nextIndex = historyIndex + 1;
        setHistoryIndex(nextIndex);
        setSchema(history[nextIndex]);
    };

    const runtimeContext = useMemo(() => ({ filters: {}, form: {}, params: {} }), []);
    const nameError = getFieldError(saveForm.errors, 'name');
    const canUndo = isCodegen ? cursorIndex + 1 < timeline.length : historyIndex > 0;
    const canRedo = isCodegen ? cursorIndex > 0 : historyIndex < history.length - 1;
    const { isActive: tabIsActive } = useWorkspaceTabScope();
    const shortcutsRef = useRef({});
    shortcutsRef.current = { active: tabIsActive !== false, undo, redo, submitSave, canUndo, canRedo, canSave: !saveForm.processing && Boolean(saveForm.data.name.trim()) };

    /** Ctrl+S salva; Ctrl+Z / Ctrl+Shift+Z desfazem e refazem a tela (fora de campos de texto, que têm o próprio desfazer). */
    useEffect(() => {
        const handleKeyDown = (event) => {
            const actions = shortcutsRef.current;

            if (!actions.active || !(event.ctrlKey || event.metaKey) || event.altKey) {
                return;
            }

            const key = event.key.toLowerCase();

            if (key === 's') {
                event.preventDefault();

                if (actions.canSave) {
                    actions.submitSave();
                }

                return;
            }

            const target = event.target;
            const typing = target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));

            if (typing || (key !== 'z' && key !== 'y')) {
                return;
            }

            const wantsRedo = key === 'y' || event.shiftKey;
            event.preventDefault();

            if (wantsRedo ? actions.canRedo : actions.canUndo) {
                (wantsRedo ? actions.redo : actions.undo)();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    return (
        <>
            {!onClose && <Head title={`Construtor de telas — ${saveForm.data.name || page.name}`} />}

            <div className="flex h-full min-h-0 flex-1 flex-col overflow-hidden bg-gradient-to-br from-slate-50 via-gray-50 to-indigo-50/40 dark:from-gray-950 dark:via-gray-950 dark:to-indigo-950/20" data-construtor-studio>
                <header className="relative z-20 flex shrink-0 items-center justify-between gap-2 border-b border-gray-200/80 bg-white/85 px-4 py-2.5 backdrop-blur-md dark:border-gray-800 dark:bg-gray-900/85">
                    <div className="flex min-w-0 flex-1 items-center gap-3">
                        <span className="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-md shadow-indigo-500/30 sm:flex">
                            <Icon name="wand-magic-sparkles" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <EditablePageTitle
                                pageId={page.id}
                                value={saveForm.data.name}
                                savedValue={page.name}
                                error={nameError}
                                onChange={handleNameChange}
                                onSave={submitSave}
                            />
                            <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                                {page.status === 'published'
                                    ? <StatusChip tone="success" icon="circle-check">Publicada</StatusChip>
                                    : <StatusChip tone="neutral" icon="file-pen">Rascunho</StatusChip>}
                                {hasUnpublishedChanges && <StatusChip tone="warning" icon="cloud-arrow-up">Alterações não publicadas</StatusChip>}
                                {nameDirty && <StatusChip tone="info" icon="pen">Nome não salvo</StatusChip>}
                                {nameError && <span className="text-[11px] text-red-600 dark:text-red-400">{nameError}</span>}
                                {restoreError && <span className="text-[11px] text-red-600 dark:text-red-400">{restoreError}</span>}
                            </div>
                        </div>
                    </div>
                    <div className="flex shrink-0 items-center gap-1.5">
                        <div className="hidden items-center rounded-lg border border-gray-200 bg-white p-0.5 shadow-sm dark:border-gray-700 dark:bg-gray-900 sm:flex" role="group" aria-label="Histórico de edição">
                            <ToolbarButton icon="rotate-left" label="Desfazer" shortcut="Ctrl+Z" showLabel={false} onClick={undo} disabled={!canUndo} className="h-8 w-8 px-0" />
                            <ToolbarButton icon="rotate-right" label="Refazer" shortcut="Ctrl+Shift+Z" showLabel={false} onClick={redo} disabled={!canRedo} className="h-8 w-8 px-0" />
                        </div>
                        <ToolbarButton icon="clock-rotate-left" label="Versões" onClick={() => setVersionsOpen(true)} className="hidden sm:inline-flex" />
                        <ToolbarButton
                            icon={saveForm.processing ? 'spinner' : 'floppy-disk'}
                            label="Salvar"
                            shortcut="Ctrl+S"
                            variant="outline"
                            onClick={submitSave}
                            disabled={saveForm.processing || !saveForm.data.name.trim()}
                            className={saveForm.processing ? '[&>i]:animate-spin' : ''}
                        />
                        <ToolbarButton icon="rocket" label="Publicar" variant="primary" onClick={() => setPublishOpen(true)} />
                        <MoreActionsMenu
                            items={[
                                { label: 'Desfazer', icon: 'rotate-left', mobileOnly: true, disabled: !canUndo, onClick: undo },
                                { label: 'Refazer', icon: 'rotate-right', mobileOnly: true, disabled: !canRedo, onClick: redo },
                                { label: 'Versões', icon: 'clock-rotate-left', mobileOnly: true, onClick: () => setVersionsOpen(true) },
                                { label: 'Tela cheia', icon: 'expand', onClick: () => setPreviewMaximized(true) },
                                { label: 'Excluir tela', icon: 'trash-can', danger: true, onClick: confirmDelete },
                            ]}
                        />
                        {onClose && (
                            <>
                                <span className="mx-1 h-6 w-px bg-gray-200 dark:bg-gray-700" aria-hidden />
                                <ToolbarButton icon="xmark" label="Fechar" shortcut="Esc" showLabel={false} onClick={onClose} className="w-9 px-0" />
                            </>
                        )}
                    </div>
                </header>

                <div className="grid min-h-0 flex-1 grid-cols-1 grid-rows-[minmax(0,1fr)_minmax(0,1fr)] gap-3 overflow-hidden p-3 lg:gap-4 lg:p-4 lg:grid-cols-[minmax(20rem,24rem)_1fr] lg:grid-rows-[minmax(0,1fr)] xl:grid-cols-[minmax(22rem,26rem)_1fr]">
                    <div className="flex h-full min-h-0 flex-col overflow-hidden">
                        <ChatPanel
                            pageId={page.id}
                            initialMessages={messages}
                            suggestions={suggestions}
                            onSchemaChange={applySchema}
                            onPlanChange={handlePlanChange}
                            onOpenVersions={() => setVersionsOpen(true)}
                            onShowPlanPreview={() => setShowPlan(true)}
                            externalPrompt={externalPrompt}
                            selectedElement={selectedElement}
                            onClearSelection={() => setSelectedElement(null)}
                            onAssistantMessage={() => setFixing(false)}
                            onUserMessage={() => {
                                autoFixCountRef.current = 0;
                            }}
                            onPageChange={(result) => {
                                setVersionCursor(null);
                                refreshVersions();

                                if (result.schema) {
                                    applySchema(result.schema);
                                }

                                const fileEntries = Array.isArray(result.fileEntries)
                                    ? result.fileEntries
                                    : Array.isArray(result.files)
                                      ? result.files
                                      : null;

                                setPageMeta((current) => {
                                    const next = { ...current };

                                    if (result.render_mode) {
                                        next.render_mode = result.render_mode;
                                    }

                                    if (fileEntries && fileEntries.length > 0) {
                                        next.files = fileEntries.map((file) => ({
                                            path: file.path,
                                            hash: file.hash ?? '',
                                        }));
                                    }

                                    return next;
                                });
                            }}
                        />
                    </div>
                    <div className="flex h-full min-h-0 flex-col overflow-hidden">
                        <PreviewPanel
                            page={{ ...page, ...pageMeta }}
                            schema={schema}
                            runtimeContext={runtimeContext}
                            device={previewDevice}
                            onDeviceChange={setPreviewDevice}
                            onMaximize={() => setPreviewMaximized(true)}
                            plan={pendingPlan}
                            showPlan={showPlan}
                            onTogglePlan={() => setShowPlan((value) => !value)}
                            selecting={selecting}
                            onToggleSelecting={() => setSelecting((value) => !value)}
                            onSelect={(element) => {
                                setSelectedElement(element);
                                setSelecting(false);
                            }}
                            onPreviewError={isCodegen ? handlePreviewError : null}
                            fixing={fixing}
                        />
                    </div>
                </div>
            </div>

            {previewMaximized && (
                <PreviewMaximizedOverlay
                    pageName={saveForm.data.name || page.name}
                    page={{ ...page, ...pageMeta }}
                    schema={schema}
                    runtimeContext={runtimeContext}
                    device={previewDevice}
                    onDeviceChange={setPreviewDevice}
                    onClose={() => setPreviewMaximized(false)}
                />
            )}

            <VersionHistoryPanel
                pageId={page.id}
                versions={versionList}
                open={versionsOpen}
                onClose={() => setVersionsOpen(false)}
                onRestore={restoreTo}
                error={restoreError}
            />

            <PublishDialog
                page={{ ...page, name: saveForm.data.name || page.name, schema }}
                menuSections={menuSections}
                open={publishOpen}
                onClose={() => setPublishOpen(false)}
            />
        </>
    );
}

export default function Studio(props) {
    return (
        <AppShell bare fillMain>
            <ConstrutorStudio {...props} />
        </AppShell>
    );
}
