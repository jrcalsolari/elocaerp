import { useEffect } from 'react';

/**
 * Fecha popovers/menus ao clicar fora do elemento referenciado.
 */
export default function useClickOutside(ref, onClose, enabled = true) {
    useEffect(() => {
        if (!enabled) {
            return undefined;
        }

        const handleMouseDown = (event) => {
            if (!ref.current || ref.current.contains(event.target)) {
                return;
            }

            onClose();
        };

        document.addEventListener('mousedown', handleMouseDown);

        return () => document.removeEventListener('mousedown', handleMouseDown);
    }, [ref, onClose, enabled]);
}
