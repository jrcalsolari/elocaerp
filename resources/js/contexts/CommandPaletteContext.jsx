import CommandPalette from '@/Components/CommandPalette/CommandPalette';
import { isCommandPaletteShortcut, isPdvTerminalActive } from '@/config/commandPalette';
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';

const CommandPaletteContext = createContext(null);

export function CommandPaletteProvider({ children }) {
    const [open, setOpen] = useState(false);

    const toggle = useCallback(() => {
        setOpen((value) => !value);
    }, []);

    const close = useCallback(() => {
        setOpen(false);
    }, []);

    useEffect(() => {
        const onKeyDown = (event) => {
            if (!isCommandPaletteShortcut(event)) {
                return;
            }

            if (isPdvTerminalActive()) {
                return;
            }

            event.preventDefault();
            toggle();
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [toggle]);

    const value = useMemo(
        () => ({
            open,
            setOpen,
            toggle,
            close,
        }),
        [close, open, toggle],
    );

    return (
        <CommandPaletteContext.Provider value={value}>
            {children}
            <CommandPalette open={open} onClose={close} />
        </CommandPaletteContext.Provider>
    );
}

export function useCommandPalette() {
    const context = useContext(CommandPaletteContext);

    if (!context) {
        throw new Error('useCommandPalette must be used within CommandPaletteProvider');
    }

    return context;
}
