import Icon from '@/Components/Icon';
import { useCallback, useEffect, useRef, useState } from 'react';

const MIN_RATIO = 0.34;
const MAX_RATIO = 0.82;
const DEFAULT_RATIO = 0.6;
const GUTTER = '1rem';

function clampRatio(value) {
    return Math.min(MAX_RATIO, Math.max(MIN_RATIO, value));
}

function readRatio(storageKey) {
    try {
        const raw = window.localStorage.getItem(`locerp-split:${storageKey}`);

        if (raw == null || raw === '') {
            return DEFAULT_RATIO;
        }

        const value = Number(raw);

        if (Number.isFinite(value) && value > 0) {
            return clampRatio(value);
        }
    } catch {
        // localStorage indisponível
    }

    return DEFAULT_RATIO;
}

function SplitButton({ label, icon, pressed = false, onClick, className = '', text = null }) {
    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            aria-pressed={pressed}
            onClick={onClick}
            className={`inline-flex h-7 items-center justify-center gap-1.5 rounded-md border border-gray-200 bg-white text-gray-500 shadow-sm hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-indigo-500 dark:hover:text-indigo-300 ${className}`}
        >
            <Icon name={icon} className="text-[11px]" />
            {text}
        </button>
    );
}

export default function ResizableSplit({
    storageKey = 'list',
    left,
    right,
    maximized = false,
    onMaximizedChange,
}) {
    const containerRef = useRef(null);
    const ratioRef = useRef(DEFAULT_RATIO);
    const dragging = useRef(false);
    const [ratio, setRatio] = useState(DEFAULT_RATIO);
    const [wide, setWide] = useState(true);

    useEffect(() => {
        const next = readRatio(storageKey);
        ratioRef.current = next;
        setRatio(next);
    }, [storageKey]);

    useEffect(() => {
        const media = window.matchMedia('(min-width: 1280px)');
        const sync = () => setWide(media.matches);
        sync();
        media.addEventListener('change', sync);

        return () => media.removeEventListener('change', sync);
    }, []);

    const persistRatio = useCallback((value) => {
        const next = clampRatio(value);
        ratioRef.current = next;
        setRatio(next);

        try {
            window.localStorage.setItem(`locerp-split:${storageKey}`, String(next));
        } catch {
            // localStorage indisponível
        }
    }, [storageKey]);

    const applyPointer = useCallback((clientX) => {
        const rect = containerRef.current?.getBoundingClientRect();

        if (!rect || rect.width <= 0) {
            return;
        }

        const next = (clientX - rect.left) / (rect.width - 16);
        const clamped = clampRatio(next);
        ratioRef.current = clamped;
        setRatio(clamped);
    }, []);

    const stopDrag = (event) => {
        if (!dragging.current) {
            return;
        }

        dragging.current = false;
        document.body.style.userSelect = '';

        if (event?.currentTarget?.hasPointerCapture?.(event.pointerId)) {
            event.currentTarget.releasePointerCapture(event.pointerId);
        }

        persistRatio(ratioRef.current);
    };

    const onPointerDown = (event) => {
        if (event.button !== 0) {
            return;
        }

        dragging.current = true;
        document.body.style.userSelect = 'none';
        event.preventDefault();
        event.currentTarget.setPointerCapture(event.pointerId);
        applyPointer(event.clientX);
    };

    const onPointerMove = (event) => {
        if (!dragging.current) {
            return;
        }

        applyPointer(event.clientX);
    };

    const nudge = (delta) => {
        persistRatio(ratioRef.current + delta);
    };

    const sideBySide = wide && !maximized;

    return (
        <div
            ref={containerRef}
            className={sideBySide ? 'flex items-stretch' : 'flex flex-col gap-4'}
        >
            <div
                className="min-w-0"
                style={sideBySide ? { width: `calc((100% - ${GUTTER}) * ${ratio})` } : undefined}
            >
                {maximized && (
                    <div className="mb-2 flex justify-end">
                        <SplitButton
                            label="Restaurar painel"
                            text="Restaurar painel"
                            icon="minimize"
                            pressed
                            onClick={() => onMaximizedChange?.(false)}
                            className="px-2.5 text-xs font-medium"
                        />
                    </div>
                )}
                {left}
            </div>

            {sideBySide && (
                <div className="relative w-4 shrink-0">
                    <div
                        role="separator"
                        aria-orientation="vertical"
                        aria-label="Redimensionar tabela"
                        aria-valuemin={Math.round(MIN_RATIO * 100)}
                        aria-valuemax={Math.round(MAX_RATIO * 100)}
                        aria-valuenow={Math.round(ratio * 100)}
                        tabIndex={0}
                        onPointerDown={onPointerDown}
                        onPointerMove={onPointerMove}
                        onPointerUp={stopDrag}
                        onPointerCancel={stopDrag}
                        onKeyDown={(event) => {
                            if (event.key === 'ArrowLeft') {
                                event.preventDefault();
                                nudge(-0.04);
                            }

                            if (event.key === 'ArrowRight') {
                                event.preventDefault();
                                nudge(0.04);
                            }
                        }}
                        className="peer absolute inset-x-0 bottom-0 top-11 cursor-col-resize touch-none focus:outline-none"
                    />
                    <span className="pointer-events-none absolute inset-y-0 left-1/2 w-px -translate-x-1/2 bg-gray-200 peer-hover:bg-indigo-400 dark:bg-gray-700 dark:peer-hover:bg-indigo-400" />
                    <div className="absolute left-1/2 top-2 z-20 -translate-x-1/2">
                        <SplitButton
                            label="Maximizar tabela"
                            icon="maximize"
                            onClick={() => onMaximizedChange?.(true)}
                            className="w-7"
                        />
                    </div>
                </div>
            )}

            {!wide && !maximized && (
                <div className="flex justify-end">
                    <SplitButton
                        label="Maximizar tabela"
                        text="Maximizar tabela"
                        icon="maximize"
                        onClick={() => onMaximizedChange?.(true)}
                        className="px-2.5 text-xs font-medium"
                    />
                </div>
            )}

            {!maximized && (
                <div className="min-w-0 flex-1">
                    {right}
                </div>
            )}
        </div>
    );
}
