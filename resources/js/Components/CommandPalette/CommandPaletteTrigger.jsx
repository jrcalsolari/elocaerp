import Icon from '@/Components/Icon';
import { commandPaletteShortcutLabel } from '@/config/commandPalette';
import { useCommandPalette } from '@/contexts/CommandPaletteContext';

export default function CommandPaletteTrigger({ className = '', fullWidth = false, compact = false, chrome = false }) {
    const { setOpen } = useCommandPalette();
    const shortcut = commandPaletteShortcutLabel();

    if (compact) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                title={`Busca rápida (${shortcut})`}
                aria-label={`Busca rápida: telas, clientes e produtos (${shortcut})`}
                className={`inline-flex items-center justify-center rounded-md p-2 text-gray-700 transition hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 dark:hover:text-gray-50 ${className}`}
            >
                <Icon name="magnifying-glass" className="text-sm" />
            </button>
        );
    }

    if (chrome) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                title={`Busca rápida (${shortcut})`}
                aria-label={`Busca rápida: telas, clientes e produtos (${shortcut})`}
                data-command-palette-trigger="chrome"
                className={`inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-700 transition hover:border-gray-400 hover:bg-gray-50 hover:text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200 dark:hover:border-gray-500 dark:hover:bg-gray-800 ${className}`}
            >
                <Icon name="magnifying-glass" className="text-[13px]" />
                <span className="hidden xl:inline">Buscar</span>
                <kbd className="rounded border border-gray-300 bg-gray-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold leading-none text-gray-700 dark:border-gray-500 dark:bg-gray-800 dark:text-gray-200">
                    {shortcut}
                </kbd>
            </button>
        );
    }

    return (
        <button
            type="button"
            onClick={() => setOpen(true)}
            title={`Busca rápida (${shortcut})`}
            aria-label={`Busca rápida: telas, clientes e produtos (${shortcut})`}
            className={`group flex min-w-0 items-center gap-2 rounded-md border border-gray-300 bg-white text-left text-xs font-medium text-gray-700 shadow-sm transition hover:border-gray-400 hover:bg-gray-50 hover:text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:border-gray-500 dark:hover:bg-gray-800 dark:hover:text-gray-50 ${
                fullWidth ? 'w-full px-3 py-2' : 'w-[min(100%,13rem)] px-2.5 py-1.5 sm:w-44 lg:w-56 xl:w-64'
            } ${className}`}
        >
            <Icon name="magnifying-glass" className="shrink-0 text-[13px]" />
            <span className="min-w-0 flex-1 truncate">
                {fullWidth ? 'Buscar telas, clientes, produtos…' : (
                    <>
                        <span className="lg:hidden">Buscar no sistema…</span>
                        <span className="hidden lg:inline">Buscar telas, clientes, produtos…</span>
                    </>
                )}
            </span>
            <kbd className="shrink-0 rounded border border-gray-300 bg-gray-50 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-gray-700 group-hover:border-gray-400 dark:border-gray-500 dark:bg-gray-900 dark:text-gray-200">
                {shortcut}
            </kbd>
        </button>
    );
}
