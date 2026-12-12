import { createContext, useCallback, useContext, useEffect, useMemo, useState, useSyncExternalStore } from 'react';

const STORAGE_KEY = 'gestaohub-theme';

const ThemeContext = createContext(null);

function resolveDark(mode) {
    return mode === 'dark';
}

function applyTheme(mode) {
    document.documentElement.classList.toggle('dark', resolveDark(mode));
    document.documentElement.style.colorScheme = resolveDark(mode) ? 'dark' : 'light';
}

function readStoredTheme() {
    const stored = localStorage.getItem(STORAGE_KEY);

    if (stored === 'light' || stored === 'dark') {
        return stored;
    }

    if (stored === 'system') {
        const resolved = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        localStorage.setItem(STORAGE_KEY, resolved);

        return resolved;
    }

    return 'light';
}

export function ThemeProvider({ children }) {
    const [theme, setThemeState] = useState(() => {
        if (typeof window === 'undefined') {
            return 'light';
        }

        return readStoredTheme();
    });

    const setTheme = useCallback((next) => {
        localStorage.setItem(STORAGE_KEY, next);
        setThemeState(next);
        applyTheme(next);
    }, []);

    useEffect(() => {
        applyTheme(theme);
    }, [theme]);

    const value = useMemo(
        () => ({
            theme,
            setTheme,
            isDark: resolveDark(theme),
        }),
        [theme],
    );

    return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme() {
    const context = useContext(ThemeContext);
    if (!context) {
        throw new Error('useTheme must be used within ThemeProvider');
    }

    return context;
}

function subscribeDocumentDarkClass(onStoreChange) {
    if (typeof document === 'undefined') {
        return () => {};
    }

    const observer = new MutationObserver(onStoreChange);
    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class', 'style'],
    });

    return () => observer.disconnect();
}

function readDocumentIsDark() {
    if (typeof document === 'undefined') {
        return false;
    }

    return document.documentElement.classList.contains('dark');
}

/**
 * Tema escuro para componentes compartilhados (ex.: Chart no bundle do preview codegen),
 * onde o React Context do shell pode não existir — usa <html class="dark"> como fonte.
 */
export function useIsDark() {
    const context = useContext(ThemeContext);
    const fromDocument = useSyncExternalStore(subscribeDocumentDarkClass, readDocumentIsDark, () => false);

    if (context) {
        return context.isDark;
    }

    return fromDocument;
}
