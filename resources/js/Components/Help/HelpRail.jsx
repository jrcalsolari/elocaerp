import CompactFormModal from '@/Components/CompactFormModal';
import Icon from '@/Components/Icon';
import { useWorkspaceTabScope } from '@/contexts/WorkspaceTabScopeContext';
import { destroyTour, isTourActive, startTour } from '@/tours/engine';
import { resolveTourSteps } from '@/tours/registry';
import { resolveTourKey } from '@/tours/context';
import { resolveVideoForTourKey } from '@/tours/videos';
import { useAutoProductTour } from '@/hooks/useAutoProductTour';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

function HelpRailButton({ icon, label, title, toneClass, active = false, onClick }) {
    return (
        <button
            type="button"
            onClick={onClick}
            title={title}
            aria-label={label}
            className={`group relative flex h-10 w-10 items-center justify-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 ${toneClass} ${
                active ? 'animate-pulse' : ''
            }`}
        >
            <Icon name={icon} className="text-sm" />
            <span className="pointer-events-none absolute right-full mr-2 hidden whitespace-nowrap rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white shadow-lg group-hover:block dark:bg-gray-800">
                {label}
            </span>
        </button>
    );
}

export default function HelpRail() {
    const { isActive } = useWorkspaceTabScope();
    const { props: pageProps } = usePage();
    const [tourRunning, setTourRunning] = useState(false);
    const [videoOpen, setVideoOpen] = useState(false);
    const [videoConfig, setVideoConfig] = useState(null);

    useAutoProductTour({ enabled: isActive !== false });

    useEffect(() => {
        const onStart = () => setTourRunning(true);
        const onClose = () => setTourRunning(false);
        window.addEventListener('gestaohub:tour-started', onStart);
        window.addEventListener('gestaohub:tour-closed', onClose);
        return () => {
            window.removeEventListener('gestaohub:tour-started', onStart);
            window.removeEventListener('gestaohub:tour-closed', onClose);
        };
    }, []);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return undefined;
        }

        const currentRoute = typeof route === 'function' ? route().current() : null;
        const onboarding = pageProps.onboarding ?? {};

        if (
            currentRoute !== 'cockpit.index'
            || window.localStorage.getItem('gestaohub.first-run-cockpit')
            || onboarding.showWizard
            || onboarding.showPendingNotice
        ) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            if (isTourActive()) {
                return;
            }

            const { badge, steps } = resolveTourSteps(pageProps);
            if (startTour(steps, { badge })) {
                window.localStorage.setItem('gestaohub.first-run-cockpit', '1');
            }
        }, 600);

        return () => window.clearTimeout(timer);
    }, [pageProps]);

    const handleTour = useCallback(() => {
        if (isTourActive()) {
            destroyTour();
            return;
        }

        const { badge, steps } = resolveTourSteps(pageProps);
        startTour(steps, { badge });
    }, [pageProps]);

    const handleVideo = useCallback(() => {
        const { key } = resolveTourKey();
        const config = resolveVideoForTourKey(key);
        if (config) {
            setVideoConfig(config);
            setVideoOpen(true);
        }
    }, []);

    if (isActive === false) {
        return null;
    }

    const { key } = resolveTourKey();
    const hasVideo = Boolean(resolveVideoForTourKey(key));

    if (tourRunning) {
        return null;
    }

    return (
        <>
            <div
                className="fixed right-0 top-1/2 z-40 -translate-y-1/2"
                data-tour="tour-help-rail"
            >
                <div className="flex flex-col overflow-hidden rounded-l-2xl border border-gray-200 bg-white shadow-lg shadow-indigo-500/10 dark:border-gray-700 dark:bg-gray-900">
                    <HelpRailButton
                        icon="route"
                        label="Tour desta tela"
                        title="Tour desta tela"
                        toneClass="bg-gradient-to-br from-indigo-600 to-violet-600 text-white hover:from-indigo-500 hover:to-violet-500 focus-visible:ring-indigo-400"
                        onClick={handleTour}
                    />
                    {hasVideo && (
                        <>
                            <div className="h-px bg-gray-200 dark:bg-gray-700" />
                            <HelpRailButton
                                icon="circle-play"
                                label="Tutorial em vídeo"
                                title="Ver tutorial em vídeo"
                                toneClass="bg-sky-600 text-white hover:bg-sky-500 focus-visible:ring-sky-400"
                                onClick={handleVideo}
                            />
                        </>
                    )}
                </div>
            </div>

            {videoConfig && (
                <CompactFormModal
                    show={videoOpen}
                    title={videoConfig.title}
                    subtitle={videoConfig.subtitle}
                    icon="circle-play"
                    maxWidth="5xl"
                    onClose={() => setVideoOpen(false)}
                    zIndex={220}
                >
                    <div className="-mx-1 overflow-hidden rounded-lg bg-black">
                        {videoOpen && (
                            <video
                                className="aspect-video w-full bg-black"
                                src={videoConfig.src}
                                controls
                                autoPlay
                                playsInline
                                preload="metadata"
                            >
                                Seu navegador não reproduz vídeo HTML5.
                            </video>
                        )}
                    </div>
                </CompactFormModal>
            )}
        </>
    );
}
