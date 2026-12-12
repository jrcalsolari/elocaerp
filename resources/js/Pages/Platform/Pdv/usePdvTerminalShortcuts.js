import { useEffect } from 'react';
import {
    PDV_SHORTCUT_EVENT,
    executePdvTerminalShortcut,
    resolvePdvTerminalShortcut,
} from '@/Pages/Platform/Pdv/pdvTerminalShortcuts';

export function usePdvTerminalShortcuts(blockedRef, handlersRef) {
    useEffect(() => {
        const handleKeyDown = (event) => {
            const action = resolvePdvTerminalShortcut(event);
            if (!action) {
                return;
            }

            if (blockedRef.current && action !== 'shortcuts') {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            executePdvTerminalShortcut(action, handlersRef.current);
        };

        const handleCustom = (event) => {
            const action = event.detail?.action;
            if (!action) {
                return;
            }

            if (blockedRef.current && action !== 'shortcuts') {
                return;
            }

            executePdvTerminalShortcut(action, handlersRef.current);
        };

        window.addEventListener('keydown', handleKeyDown, true);
        window.addEventListener(PDV_SHORTCUT_EVENT, handleCustom);

        return () => {
            window.removeEventListener('keydown', handleKeyDown, true);
            window.removeEventListener(PDV_SHORTCUT_EVENT, handleCustom);
        };
    }, [blockedRef, handlersRef]);
}
