import '@fortawesome/fontawesome-free/css/all.min.css';
import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import AppErrorBoundary from '@/Components/AppErrorBoundary';
import WorkspaceTabPageHost from '@/Components/WorkspaceTabPageHost';
import { ConfirmProvider } from '@/Components/ConfirmDialog';
import { ToastProvider } from '@/Components/FlashToast';
import FiscalEventAutoPrint from '@/Components/FiscalEventAutoPrint';
import SaleBillResultFlash from '@/Components/SaleBillResultFlash';
import { PrintPreviewProvider } from '@/Components/PrintPreviewModal';
import AppShell from '@/Layouts/AppShell';
import { CockpitVoiceProvider } from '@/contexts/CockpitVoiceContext';
import { CommandPaletteProvider } from '@/contexts/CommandPaletteContext';
import { HoistedPageProvider } from '@/contexts/HoistedPageContext';
import { RelationModalProvider } from '@/contexts/RelationModalContext';
import { RealtimeProvider } from '@/contexts/RealtimeContext';
import { ThemeProvider } from '@/contexts/ThemeContext';
import { WorkspaceTabsProvider } from '@/contexts/WorkspaceTabsContext';
import { setPublicAssetBase } from '@/utils/publicAsset';

const appName = import.meta.env.VITE_APP_NAME || 'Gestão Hub';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        if (!el) {
            return;
        }

        setPublicAssetBase(props.initialPage?.props?.publicAssetBase ?? '');

        const root = createRoot(el);

        root.render(
            <App {...props}>
                {({ Component, props: pageProps, key: pageKey }) => {
                    if (pageProps?.publicAssetBase !== undefined) {
                        setPublicAssetBase(pageProps.publicAssetBase);
                    }

                    if (pageProps?.construtor?.allowedExternalHosts) {
                        window.__construtorAllowedHosts = pageProps.construtor.allowedExternalHosts;
                    }

                    if (!Component) {
                        return null;
                    }

                    const user = pageProps?.auth?.user;

                    if (!user) {
                        return (
                            <AppErrorBoundary>
                                <Component {...pageProps} key={pageKey} />
                            </AppErrorBoundary>
                        );
                    }

                    let initialRoute = 'cockpit.index';

                    try {
                        if (typeof route === 'function') {
                            initialRoute = route().current() || 'cockpit.index';
                        }
                    } catch {
                        initialRoute = 'cockpit.index';
                    }

                    return (
                        <AppErrorBoundary>
                        <ThemeProvider>
                            <ConfirmProvider>
                                <PrintPreviewProvider>
                                <FiscalEventAutoPrint />
                                <ToastProvider>
                                <RealtimeProvider>
                                    <SaleBillResultFlash />
                                    <RelationModalProvider>
                                        <WorkspaceTabsProvider initialRoute={initialRoute || 'cockpit.index'}>
                                        <CockpitVoiceProvider>
                                        <CommandPaletteProvider>
                                        <AppShell bare>
                                            <HoistedPageProvider>
                                                <WorkspaceTabPageHost
                                                    Component={Component}
                                                    pageProps={pageProps}
                                                    pageKey={pageKey}
                                                />
                                            </HoistedPageProvider>
                                        </AppShell>
                                        </CommandPaletteProvider>
                                        </CockpitVoiceProvider>
                                        </WorkspaceTabsProvider>
                                    </RelationModalProvider>
                                </RealtimeProvider>
                                </ToastProvider>
                                </PrintPreviewProvider>
                            </ConfirmProvider>
                        </ThemeProvider>
                        </AppErrorBoundary>
                    );
                }}
            </App>,
        );
    },
    progress: {
        color: '#4B5563',
    },
}).catch((error) => {
    console.error('[Gestão Hub] Inertia failed:', error);
    const target = document.getElementById('app');
    if (target) {
        target.textContent = `Erro ao carregar: ${error?.message || error}`;
    }
});
