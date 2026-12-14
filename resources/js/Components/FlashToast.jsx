import { visitDeliversFlash } from '@/utils/ephemeralFlash';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const TONES = {
    success: {
        box: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/80 dark:text-emerald-100',
        icon: 'circle-check',
    },
    error: {
        box: 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/80 dark:text-rose-100',
        icon: 'circle-exclamation',
    },
};

let noticeId = 0;

function readFlash(flash) {
    const error = typeof flash?.error === 'string' ? flash.error : null;
    const success = typeof flash?.success === 'string' ? flash.success : null;

    if (!error && !success) {
        return null;
    }

    return {
        tone: error ? 'error' : 'success',
        message: error || success,
        id: ++noticeId,
    };
}

function applyFlash(flash, setVisible) {
    const next = readFlash(flash);

    if (next) {
        setVisible(next);
    }
}

export function ToastProvider({ children }) {
    return (
        <>
            {children}
            <FlashToast />
        </>
    );
}

export default function FlashToast() {
    const pageFlash = usePage().props.flash ?? {};
    const flashRef = useRef(pageFlash);
    const [visible, setVisible] = useState(() => readFlash(pageFlash));

    flashRef.current = pageFlash;

    useEffect(() => {
        applyFlash(pageFlash, setVisible);
    }, [pageFlash?.success, pageFlash?.error]);

    useEffect(() => {
        const visitRef = { current: null };

        const unsubscribeStart = router.on('start', (event) => {
            visitRef.current = event.detail?.visit ?? null;
        });

        // withErrors() dispara `error` e não `success`. O texto pode repetir;
        // só a visita que trouxe `flash` reabre o aviso. Partial sem `flash` no
        // `only` apenas preserva a prop anterior.
        const unsubscribeSuccess = router.on('success', (event) => {
            if (!visitDeliversFlash(visitRef.current)) {
                return;
            }

            applyFlash(event.detail?.page?.props?.flash, setVisible);
        });

        const unsubscribeError = router.on('error', (event) => {
            const errors = event.detail?.errors ?? {};
            const message = Object.values(errors)
                .flat()
                .find((value) => typeof value === 'string' && value.trim() !== '');

            if (message) {
                setVisible({
                    tone: 'error',
                    message,
                    id: ++noticeId,
                });

                return;
            }

            if (!visitDeliversFlash(visitRef.current)) {
                return;
            }

            applyFlash(flashRef.current, setVisible);
        });

        const unsubscribeFlash = router.on('flash', (event) => {
            applyFlash(event.detail?.flash, setVisible);
        });

        const onEphemeralFlash = (event) => {
            const message = event.detail?.message;
            const tone = event.detail?.tone === 'error' ? 'error' : 'success';

            if (typeof message === 'string' && message.trim() !== '') {
                setVisible({
                    tone,
                    message,
                    id: ++noticeId,
                });
            }
        };

        window.addEventListener('gestaohub:ephemeral-flash', onEphemeralFlash);

        return () => {
            unsubscribeStart();
            unsubscribeSuccess();
            unsubscribeError();
            unsubscribeFlash();
            window.removeEventListener('gestaohub:ephemeral-flash', onEphemeralFlash);
        };
    }, []);

    useEffect(() => {
        if (!visible) {
            return undefined;
        }

        const timer = window.setTimeout(() => setVisible(null), 5000);

        return () => window.clearTimeout(timer);
    }, [visible]);

    if (!visible) {
        return null;
    }

    const visual = TONES[visible.tone] ?? TONES.success;

    return (
        <div
            key={visible.id}
            className="pointer-events-none fixed right-4 top-16 z-[250] w-[min(24rem,calc(100vw-2rem))]"
            role="status"
            aria-live="polite"
        >
            <div className={`pointer-events-auto flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-lg ${visual.box}`}>
                <i className={`fa-solid fa-${visual.icon} mt-0.5 shrink-0`} aria-hidden />
                <p className="flex-1">{visible.message}</p>
                <button
                    type="button"
                    className="rounded-md p-0.5 opacity-70 hover:opacity-100"
                    aria-label="Fechar aviso"
                    onClick={() => setVisible(null)}
                >
                    <i className="fa-solid fa-xmark" aria-hidden />
                </button>
            </div>
        </div>
    );
}
