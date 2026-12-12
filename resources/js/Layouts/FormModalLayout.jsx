import FullscreenModal from '@/Components/FullscreenModal';
import { inferFormModalIcon, inferFormModalTone, resolveFormTone } from '@/config/formVisual';
import { guessModalParentRoute } from '@/config/routePresentation';
import { router } from '@inertiajs/react';
import { createContext, useCallback, useContext, useMemo, useState } from 'react';

export const FormModalContext = createContext(null);

export function useFormModal() {
    return useContext(FormModalContext);
}

export default function FormModalLayout({
    title,
    subtitle = null,
    icon = null,
    tone = null,
    header = null,
    cancelHref = null,
    onClose = null,
    headerActions = null,
    actions = null,
    mainClassName = '',
    children,
    zIndex = 200,
    tourOverlay = null,
}) {
    const resolvedIcon = icon ?? inferFormModalIcon(title);
    const resolvedTone = resolveFormTone(tone ?? inferFormModalTone(title));
    const [footerContent, setFooterContent] = useState(null);
    const [tabBarContent, setTabBarContent] = useState(null);
    const [headerExtra, setHeaderExtra] = useState(null);
    const footer = actions ?? footerContent;

    const close = useCallback(() => {
        if (onClose) {
            onClose();
            return;
        }

        if (cancelHref) {
            router.visit(cancelHref, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
            return;
        }

        const parentRoute = guessModalParentRoute(route().current());
        router.visit(route(parentRoute), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, [cancelHref, onClose]);

    const contextValue = useMemo(
        () => ({
            setFooter: setFooterContent,
            setTabBar: setTabBarContent,
            setHeaderExtra,
        }),
        [],
    );

    return (
        <FormModalContext.Provider value={contextValue}>
            <FullscreenModal show onClose={close} zIndex={zIndex}>
                <div
                    className="flex h-full min-h-0 flex-col"
                    {...(tourOverlay ? { 'data-tour-surface': 'overlay', 'data-tour-overlay': tourOverlay } : {})}
                >
                <header className="relative shrink-0 border-b border-gray-200 dark:border-gray-800" data-tour="tour-modal-title">
                    <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-violet-500 to-sky-400" />
                    <div className="flex items-center justify-between gap-3 bg-gradient-to-r from-indigo-50/90 via-white to-violet-50/70 px-4 py-2.5 dark:from-indigo-950/50 dark:via-gray-950 dark:to-violet-950/30 sm:px-5">
                        {header ?? (
                            <div className="flex min-w-0 items-center gap-2.5">
                                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg shadow-sm ${resolvedTone.icon}`}>
                                    <i className={`fa-solid fa-${resolvedIcon} text-sm`} aria-hidden />
                                </span>
                                <div className="min-w-0">
                                    {typeof title === 'string' ? (
                                        <h1 className="truncate text-base font-semibold text-gray-900 dark:text-gray-100">
                                            {title}
                                        </h1>
                                    ) : (
                                        title
                                    )}
                                    {subtitle && (
                                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{subtitle}</p>
                                    )}
                                </div>
                            </div>
                        )}
                        <div className="flex shrink-0 items-center gap-2">
                            {headerExtra}
                            {headerActions}
                            <button
                                type="button"
                                onClick={close}
                                className="rounded-md p-1.5 text-gray-500 hover:bg-white/80 hover:text-gray-800 dark:hover:bg-gray-800 dark:hover:text-gray-100"
                                aria-label="Fechar"
                            >
                                <i className="fa-solid fa-xmark" />
                            </button>
                        </div>
                    </div>
                </header>

                {tabBarContent && (
                    <div className="shrink-0 border-b border-gray-200 bg-white/90 px-4 dark:border-gray-800 dark:bg-gray-950/90 sm:px-5" data-tour="tour-modal-tabs">
                        {tabBarContent}
                    </div>
                )}

                <main
                    className={`form-canvas flex min-h-0 flex-1 flex-col overflow-y-auto px-4 py-3 sm:px-5 sm:py-4 ${mainClassName}`.trim()}
                    data-tour="tour-modal-body"
                >
                    {children}
                </main>

                {footer && (
                    <footer className="flex shrink-0 border-t border-gray-200 bg-gradient-to-r from-white via-white to-indigo-50/50 px-4 py-2.5 dark:border-gray-800 dark:from-gray-950 dark:via-gray-950 dark:to-indigo-950/30 sm:px-5" data-tour="tour-modal-actions">
                        {footer}
                    </footer>
                )}
                </div>
            </FullscreenModal>
        </FormModalContext.Provider>
    );
}
