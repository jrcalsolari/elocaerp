import Modal from '@/Components/Modal';
import { inferFormModalIcon, inferFormModalTone, resolveFormTone } from '@/config/formVisual';
import { FormModalContext } from '@/Layouts/FormModalLayout';
import { useMemo, useState } from 'react';

/**
 * Shell de formulário compacto (sm–xl) com footer fixo via FormActions/FormModalFooter.
 */
export default function CompactFormModal({
    show = true,
    title,
    subtitle = null,
    icon = null,
    tone = null,
    maxWidth = 'lg',
    onClose,
    children,
    headerActions = null,
    zIndex = 50,
    tourOverlay = null,
}) {
    const resolvedIcon = icon ?? inferFormModalIcon(title);
    const resolvedTone = resolveFormTone(tone ?? inferFormModalTone(title));
    const [footerContent, setFooterContent] = useState(null);
    const [tabBarContent, setTabBarContent] = useState(null);
    const [headerExtra, setHeaderExtra] = useState(null);

    const contextValue = useMemo(
        () => ({
            setFooter: setFooterContent,
            setTabBar: setTabBarContent,
            setHeaderExtra,
        }),
        [],
    );

    const handleClose = (event) => {
        event?.stopPropagation?.();
        onClose?.();
    };

    return (
        <FormModalContext.Provider value={contextValue}>
            <Modal show={show} maxWidth={maxWidth} onClose={onClose} zIndex={zIndex} usePortal>
                <div
                    className="flex max-h-[85vh] flex-col"
                    {...(tourOverlay ? { 'data-tour-surface': 'overlay', 'data-tour-overlay': tourOverlay } : {})}
                >
                    <header className="relative shrink-0 border-b border-gray-200 dark:border-gray-700" data-tour="tour-modal-title">
                        <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-violet-500 to-sky-400" />
                        <div className="flex items-center justify-between gap-3 bg-gradient-to-r from-indigo-50/90 via-white to-violet-50/60 px-4 py-2.5 dark:from-indigo-950/40 dark:via-gray-900 dark:to-violet-950/20">
                            <div className="flex min-w-0 items-center gap-2.5">
                                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${resolvedTone.icon}`}>
                                    <i className={`fa-solid fa-${resolvedIcon} text-sm`} aria-hidden />
                                </span>
                                <div className="min-w-0">
                                    <h2 className="truncate text-base font-semibold text-gray-900 dark:text-gray-100">
                                        {title}
                                    </h2>
                                    {subtitle && (
                                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{subtitle}</p>
                                    )}
                                </div>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                {headerExtra}
                                {headerActions}
                                <button
                                    type="button"
                                    onClick={handleClose}
                                    className="rounded-md p-1.5 text-gray-500 hover:bg-white/80 hover:text-gray-800 dark:hover:bg-gray-800"
                                    aria-label="Fechar"
                                >
                                    <i className="fa-solid fa-xmark" />
                                </button>
                            </div>
                        </div>
                    </header>

                    {tabBarContent && (
                        <div className="shrink-0 border-b border-gray-200 bg-white/90 px-4 dark:border-gray-700 dark:bg-gray-900/90" data-tour="tour-modal-tabs">
                            {tabBarContent}
                        </div>
                    )}

                    <main className="form-canvas min-h-0 flex-1 overflow-y-auto px-4 py-3" data-tour="tour-modal-body">{children}</main>

                    {footerContent && (
                        <footer className="shrink-0 border-t border-gray-200 bg-gradient-to-r from-white to-indigo-50/40 px-4 py-3 dark:border-gray-700 dark:from-gray-900 dark:to-indigo-950/20" data-tour="tour-modal-actions">
                            {footerContent}
                        </footer>
                    )}
                </div>
            </Modal>
        </FormModalContext.Provider>
    );
}
