import Icon from '@/Components/Icon';
import { toolAccent } from './toolAccents';

/**
 * Estado inicial do copiloto: as ferramentas mais úteis desta tela como cartões de ação (um clique).
 */
export default function CopilotToolCards({ capabilities, disabled, onSelect, onShowAll }) {
    const tools = (capabilities?.featured ?? []).filter((tool) => tool.available).slice(0, 4);
    const totalTools = (capabilities?.all ?? []).filter((tool) => tool.section !== 'contextual').length;

    if (tools.length === 0) {
        return null;
    }

    return (
        <div className="mt-5">
            <p className="px-1 pb-2 text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                Comece por aqui
            </p>
            <div className="grid grid-cols-2 gap-2">
                {tools.map((tool, index) => (
                    <button
                        key={tool.key}
                        type="button"
                        disabled={disabled}
                        onClick={() => onSelect(tool)}
                        style={{ animationDelay: `${60 + index * 60}ms` }}
                        className="copilot-animate-bubble-in group relative flex flex-col items-start gap-2.5 overflow-hidden rounded-2xl border border-gray-200/80 bg-white/90 p-3 text-left shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-lg hover:shadow-indigo-500/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/50 disabled:opacity-50 dark:border-gray-700/80 dark:bg-gray-900/80 dark:hover:border-indigo-800"
                    >
                        <span className={`flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-md ${toolAccent(tool.key)}`}>
                            <Icon name={tool.icon} className="text-sm" />
                        </span>
                        <span className="min-w-0">
                            <span className="block text-[13px] font-semibold leading-tight text-gray-900 dark:text-gray-100">{tool.label}</span>
                            <span className="mt-1 line-clamp-2 block text-[11px] leading-snug text-gray-500 dark:text-gray-400">{tool.description}</span>
                        </span>
                        <Icon name="arrow-right" className="absolute right-3 top-3.5 text-[10px] text-gray-300 opacity-0 transition group-hover:translate-x-0.5 group-hover:text-indigo-500 group-hover:opacity-100" />
                    </button>
                ))}
            </div>
            {onShowAll && totalTools > tools.length && (
                <button
                    type="button"
                    disabled={disabled}
                    onClick={onShowAll}
                    title="Ver todas as ferramentas inteligentes ( / )"
                    className="mt-2 flex w-full items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-[12px] font-medium text-indigo-600 transition hover:bg-indigo-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/50 disabled:opacity-50 dark:text-indigo-400 dark:hover:bg-indigo-950/40"
                >
                    <Icon name="table-cells-large" className="text-[11px]" />
                    Todas as ferramentas ({totalTools})
                </button>
            )}
        </div>
    );
}
