import Icon from '@/Components/Icon';
import { cockpitVoiceShortcutLabel } from '@/config/cockpitVoice';
import { useCockpitVoice } from '@/contexts/CockpitVoiceContext';
import { usePage } from '@inertiajs/react';

export default function CockpitVoiceTrigger({ className = '', fullWidth = false, compact = false }) {
    const { requestOpen } = useCockpitVoice();
    const agentName = usePage().props.cockpitVoiceAgentName ?? 'Gia';
    const shortcut = cockpitVoiceShortcutLabel();

    const handleClick = () => requestOpen({ welcome: false });

    if (compact) {
        return (
            <button
                type="button"
                onClick={handleClick}
                title={`Assistente de voz (${shortcut})`}
                aria-label={`Assistente de voz: pergunte à ${agentName} (${shortcut})`}
                className={`inline-flex items-center justify-center rounded-md p-2 text-indigo-500 transition hover:bg-indigo-50 hover:text-indigo-700 dark:text-indigo-400 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-300 ${className}`}
            >
                <Icon name="robot" className="text-sm" />
            </button>
        );
    }

    return (
        <button
            type="button"
            onClick={handleClick}
            title={`Assistente de voz (${shortcut})`}
            aria-label={`Assistente de voz: pergunte à ${agentName} (${shortcut})`}
            className={`group flex min-w-0 items-center gap-2 rounded-md border border-indigo-200/80 bg-indigo-50/70 text-left text-xs text-indigo-600 shadow-sm transition hover:border-indigo-300 hover:bg-indigo-100 hover:text-indigo-700 dark:border-indigo-800/70 dark:bg-indigo-950/40 dark:text-indigo-300 dark:hover:border-indigo-700 dark:hover:bg-indigo-950/60 dark:hover:text-indigo-200 ${
                fullWidth ? 'w-full px-3 py-2' : 'w-[min(100%,13rem)] px-2.5 py-1.5 sm:w-40 lg:w-48 xl:w-56'
            } ${className}`}
        >
            <Icon name="robot" className="shrink-0 text-[13px] opacity-80" />
            <span className="min-w-0 flex-1 truncate">
                {fullWidth ? `Pergunte à ${agentName}…` : (
                    <>
                        <span className="lg:hidden">Assistente de voz…</span>
                        <span className="hidden lg:inline">Pergunte à {agentName}…</span>
                    </>
                )}
            </span>
            <kbd className="shrink-0 rounded border border-indigo-200 bg-white px-1.5 py-0.5 text-[10px] font-medium leading-none text-indigo-400 group-hover:border-indigo-300 group-hover:text-indigo-500 dark:border-indigo-700 dark:bg-gray-900 dark:text-indigo-500 dark:group-hover:border-indigo-600">
                {shortcut}
            </kbd>
        </button>
    );
}
