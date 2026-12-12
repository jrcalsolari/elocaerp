import { useCallback, useEffect, useRef, useState } from 'react';

const COLLAPSED_KEY = 'gestaohub-sidebar-collapsed';
const WIDTH_KEY = 'gestaohub-sidebar-width';

export const SIDEBAR_COLLAPSED_WIDTH = 64;
export const SIDEBAR_MIN_WIDTH = 200;
export const SIDEBAR_MAX_WIDTH = 480;
export const SIDEBAR_DEFAULT_WIDTH = 224;

function readCollapsed() {
    if (typeof window === 'undefined') {
        return false;
    }

    return localStorage.getItem(COLLAPSED_KEY) === 'true';
}

function clampWidth(value) {
    return Math.min(SIDEBAR_MAX_WIDTH, Math.max(SIDEBAR_MIN_WIDTH, Math.round(value)));
}

function readWidth() {
    if (typeof window === 'undefined') {
        return SIDEBAR_DEFAULT_WIDTH;
    }

    const stored = Number.parseInt(localStorage.getItem(WIDTH_KEY) ?? '', 10);

    return Number.isFinite(stored) ? clampWidth(stored) : SIDEBAR_DEFAULT_WIDTH;
}

export default function useSidebarCollapsed() {
    const [collapsed, setCollapsedState] = useState(readCollapsed);
    const [width, setWidthState] = useState(readWidth);
    const [resizing, setResizing] = useState(false);
    const dragRef = useRef(null);

    useEffect(() => {
        localStorage.setItem(COLLAPSED_KEY, collapsed ? 'true' : 'false');
    }, [collapsed]);

    useEffect(() => {
        localStorage.setItem(WIDTH_KEY, String(width));
    }, [width]);

    const toggle = useCallback(() => {
        setCollapsedState((prev) => !prev);
    }, []);

    const setCollapsed = useCallback((value) => {
        setCollapsedState(Boolean(value));
    }, []);

    const setWidth = useCallback((value) => {
        setWidthState(clampWidth(value));
    }, []);

    const startResize = useCallback((event) => {
        if (event.button != null && event.button !== 0) {
            return;
        }

        event.preventDefault();
        const startX = event.clientX;
        const startWidth = collapsed ? SIDEBAR_COLLAPSED_WIDTH : width;

        dragRef.current = { startX, startWidth, wasCollapsed: collapsed };
        setResizing(true);

        const onMove = (moveEvent) => {
            const drag = dragRef.current;
            if (!drag) {
                return;
            }

            const next = drag.startWidth + (moveEvent.clientX - drag.startX);

            if (drag.wasCollapsed && next >= SIDEBAR_MIN_WIDTH) {
                setCollapsedState(false);
                setWidthState(clampWidth(next));
                return;
            }

            if (!drag.wasCollapsed) {
                setWidthState(clampWidth(next));
            }
        };

        const onUp = () => {
            dragRef.current = null;
            setResizing(false);
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
        };

        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onUp);
    }, [collapsed, width]);

    return {
        collapsed,
        toggle,
        setCollapsed,
        width,
        setWidth,
        resizing,
        startResize,
        displayWidth: collapsed ? SIDEBAR_COLLAPSED_WIDTH : width,
    };
}
