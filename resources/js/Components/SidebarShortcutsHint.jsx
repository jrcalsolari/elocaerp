import Icon from '@/Components/Icon';
import { commandPaletteShortcutLabel } from '@/config/commandPalette';
import { cockpitVoiceShortcutLabel } from '@/config/cockpitVoice';
import { useCommandPalette } from '@/contexts/CommandPaletteContext';
import { useCockpitVoice } from '@/contexts/CockpitVoiceContext';
import { usePage } from '@inertiajs/react';

function ShortcutKey({ children }) {
    return (
        <kbd className="rounded border border-white/15 bg-white/10 px-1 py-0.5 font-mono text-[10px] font-semibold text-slate-200 dark:border-gray-500 dark:bg-gray-800 dark:text-gray-200">
            {children}
        </kbd>
    );
}

export default function SidebarShortcutsHint({ collapsed = false }) {
    const { setOpen } = useCommandPalette();
    const { requestOpen } = useCockpitVoice();
    const agentName = usePage().props.cockpitVoiceAgentName ?? 'Gia';
    const searchShortcut = commandPaletteShortcutLabel();
    const voiceShortcut = cockpitVoiceShortcutLabel();

    const iconButtonClass =
        'flex w-full items-center justify-center rounded-md p-2 text-slate-300 transition hover:bg-white/10 hover:text-white dark:text-gray-200 dark:hover:bg-gray-800 dark:hover:text-gray-50';

    if (collapsed) {
        return (
            <div className="shrink-0 space-y-0.5 border-t border-white/10 p-2 dark:border-gray-700">
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    title={`Buscar (${searchShortcut})`}
                    aria-label={`Busca rápida (${searchShortcut})`}
                    className={iconButtonClass}
                >
                    <Icon name="magnifying-glass" className="text-sm" />
                </button>
                <button
                    type="button"
                    onClick={() => requestOpen({ welcome: false })}
                    data-tour="gia-shortcut"
                    title={`${agentName} (${voiceShortcut})`}
                    aria-label={`Assistente de voz: ${agentName} (${voiceShortcut})`}
                    className={iconButtonClass}
                >
                    <Icon name="robot" className="text-sm" />
                </button>
            </div>
        );
    }

    return (
        <div className="shrink-0 border-t border-white/10 px-3 py-2.5 dark:border-gray-700">
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] font-medium text-slate-300 dark:text-gray-200">
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="inline-flex items-center gap-1 transition hover:text-white dark:hover:text-white"
                >
                    <ShortcutKey>{searchShortcut}</ShortcutKey>
                    <span>buscar</span>
                </button>
                <span aria-hidden className="text-slate-500 dark:text-gray-500">·</span>
                <button
                    type="button"
                    onClick={() => requestOpen({ welcome: false })}
                    data-tour="gia-shortcut"
                    className="inline-flex items-center gap-1 transition hover:text-indigo-300 dark:hover:text-indigo-300"
                >
                    <ShortcutKey>{voiceShortcut}</ShortcutKey>
                    <span>{agentName}</span>
                </button>
            </div>
        </div>
    );
}
