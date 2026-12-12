import { isElementVisible } from '@/utils/copilotIntro';
import { useEffect, useRef } from 'react';

export function isCopilotHotkey(event) {
    return (event.ctrlKey || event.metaKey) && ! event.altKey && ! event.shiftKey && (event.key === 'j' || event.key === 'J');
}

/**
 * Ctrl/⌘+J abre/fecha o copiloto da tela visível (Esc é tratado pelo próprio painel).
 * Só reage a instância cujo botão (anchorRef) está visível — abas de workspace escondidas ficam de fora.
 */
export function useCopilotHotkey({ anchorRef, open, onOpen, onClose }) {
    const handlersRef = useRef({ open, onOpen, onClose });
    handlersRef.current = { open, onOpen, onClose };

    useEffect(() => {
        const handleKeyDown = (event) => {
            const { open: isOpen, onOpen: openFn, onClose: closeFn } = handlersRef.current;

            if (isCopilotHotkey(event)) {
                if (! isOpen && ! isElementVisible(anchorRef.current)) {
                    return;
                }

                event.preventDefault();

                if (isOpen) {
                    closeFn?.();
                } else {
                    openFn?.();
                }
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [anchorRef]);
}
