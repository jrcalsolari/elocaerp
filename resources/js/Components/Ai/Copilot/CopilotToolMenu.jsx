import Icon from '@/Components/Icon';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import InvestigateTargets from './panels/InvestigateTargets';
import SimulationPicker from './panels/SimulationPicker';
import { normalizeSearch, toolAccent } from './toolAccents';

const OPTION_PANELS = {
    decision_simulator: SimulationPicker,
    investigate: InvestigateTargets,
    delegate_to_agent: InvestigateTargets,
    create_tool: InvestigateTargets,
};

const SECTION_ORDER = { analysis: 0, creation: 1, integration: 2 };

const SECTION_HEADERS = { creation: 'Criação', integration: 'Integração · Central de Agentes' };

/**
 * Menu de comandos das ferramentas do copiloto, ancorado no campo de mensagem.
 * Abre pelo botão ✦ ou digitando "/" — busca, setas e Enter; ferramentas guiadas abrem o 2º passo aqui mesmo.
 */
export default function CopilotToolMenu({
    open,
    query = '',
    capabilities,
    initialTool = null,
    disabled = false,
    onClose,
    onRun,
    loadOptions,
    savedTools = [],
    onOpenSavedTool = null,
}) {
    const [activeIndex, setActiveIndex] = useState(0);
    const [step, setStep] = useState(null);
    const listRef = useRef(null);
    const normalizedQuery = normalizeSearch(query);

    const tools = useMemo(() => {
        // "Contextuais" (ex.: Nunca mais deixe isso acontecer) só existem como botão nos resultados.
        const all = (capabilities?.all ?? []).filter((tool) => tool.section !== 'contextual');
        const matches = normalizedQuery === ''
            ? all
            : all.filter((tool) => normalizeSearch(`${tool.label} ${tool.description}`).includes(normalizedQuery));
        const bySection = (a, b) => (SECTION_ORDER[a.section] ?? 0) - (SECTION_ORDER[b.section] ?? 0);

        return [
            ...matches.filter((tool) => tool.available).sort(bySection),
            ...matches.filter((tool) => ! tool.available).sort(bySection),
        ];
    }, [capabilities, normalizedQuery]);

    const availableCount = tools.filter((tool) => tool.available).length;

    const matchingSavedTools = useMemo(() => (normalizedQuery === ''
        ? savedTools
        : savedTools.filter((tool) => normalizeSearch(`${tool.name} ${tool.description ?? ''}`).includes(normalizedQuery))
    ), [savedTools, normalizedQuery]);

    const openOptions = useCallback(async (tool) => {
        setStep({ tool, options: null, loading: true, error: null });

        try {
            const options = await loadOptions(tool.key);
            setStep({ tool, options, loading: false, error: null });
        } catch (error) {
            setStep({ tool, options: null, loading: false, error: error?.response?.data?.message || 'Não foi possível carregar as opções.' });
        }
    }, [loadOptions]);

    const choose = useCallback((tool) => {
        if (! tool?.available || disabled) {
            return;
        }

        if (tool.interaction !== 'instant' && tool.has_options && OPTION_PANELS[tool.key]) {
            openOptions(tool);

            return;
        }

        onRun(tool, {});
        onClose();
    }, [disabled, onClose, onRun, openOptions]);

    useEffect(() => {
        if (! open) {
            setStep(null);

            return;
        }

        setActiveIndex(0);

        if (initialTool) {
            choose(initialTool);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, initialTool]);

    useEffect(() => {
        setActiveIndex(0);
    }, [normalizedQuery]);

    useEffect(() => {
        if (! open) {
            return undefined;
        }

        // Captura no window: o foco fica no campo de mensagem, mas setas/Enter/Esc pertencem ao menu.
        const handleKey = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                step ? setStep(null) : onClose();

                return;
            }

            if (step || availableCount === 0) {
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                event.stopPropagation();
                setActiveIndex((index) => (index + (event.key === 'ArrowDown' ? 1 : -1) + availableCount) % availableCount);
            } else if (event.key === 'Enter' && ! event.shiftKey) {
                event.preventDefault();
                event.stopPropagation();
                choose(tools[activeIndex]);
            }
        };

        window.addEventListener('keydown', handleKey, true);

        return () => window.removeEventListener('keydown', handleKey, true);
    }, [open, step, availableCount, activeIndex, tools, choose, onClose]);

    useEffect(() => {
        listRef.current?.querySelector(`[data-index="${activeIndex}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [activeIndex]);

    if (! open) {
        return null;
    }

    const Panel = step ? OPTION_PANELS[step.tool.key] : null;

    return (
        <div
            role="dialog"
            aria-label="Ferramentas do copiloto"
            className="copilot-animate-bubble-in absolute inset-x-3 bottom-full z-20 mb-2 overflow-hidden rounded-2xl border border-gray-200/80 bg-white/95 shadow-2xl shadow-indigo-950/15 ring-1 ring-black/5 backdrop-blur-xl dark:border-gray-700 dark:bg-gray-900/95"
        >
            <div className="flex items-center gap-2 border-b border-gray-100 px-3 py-2 dark:border-gray-800">
                {step ? (
                    <button
                        type="button"
                        onClick={() => setStep(null)}
                        className="flex h-6 w-6 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800"
                        aria-label="Voltar"
                    >
                        <Icon name="arrow-left" className="text-[10px]" />
                    </button>
                ) : (
                    <Icon name="wand-magic-sparkles" className="text-xs text-violet-500" />
                )}
                <p className="flex-1 truncate text-xs font-semibold text-gray-700 dark:text-gray-200">
                    {step ? step.tool.label : normalizedQuery ? `Ferramentas com “${query}”` : 'Ferramentas inteligentes'}
                </p>
                <kbd className="rounded border border-gray-200 px-1.5 py-0.5 font-sans text-[10px] text-gray-400 dark:border-gray-700">Esc</kbd>
            </div>

            <div className="max-h-80 overflow-y-auto">
                {step ? (
                    <>
                        {step.loading && (
                            <div className="space-y-2 p-3">
                                {[0, 1, 2].map((item) => <div key={item} className="h-10 animate-pulse rounded-xl bg-gray-100 dark:bg-gray-800" />)}
                            </div>
                        )}
                        {step.error && <p className="px-3 py-4 text-center text-xs text-red-600">{step.error}</p>}
                        {Panel && step.options && (
                            <Panel
                                options={step.options}
                                disabled={disabled}
                                onPick={(input) => {
                                    onRun(step.tool, input);
                                    onClose();
                                }}
                            />
                        )}
                    </>
                ) : tools.length === 0 && matchingSavedTools.length === 0 ? (
                    <p className="px-3 py-6 text-center text-xs text-gray-500">Nenhuma ferramenta encontrada. Continue digitando para perguntar ao copiloto.</p>
                ) : (
                    <>
                    <ul ref={listRef} role="listbox" className="space-y-0.5 p-1.5">
                        {tools.map((tool, index) => {
                            const active = tool.available && index === activeIndex;
                            const sectionHeader = SECTION_HEADERS[tool.section]
                                && tools.findIndex((item) => item.section === tool.section) === index
                                ? SECTION_HEADERS[tool.section]
                                : null;

                            return (
                                <li key={tool.key} role="option" aria-selected={active} aria-disabled={! tool.available}>
                                    {sectionHeader && (
                                        <p className="px-2.5 pb-1 pt-2 text-[10px] font-semibold uppercase tracking-wider text-gray-400">{sectionHeader}</p>
                                    )}
                                    <button
                                        type="button"
                                        data-index={index}
                                        disabled={! tool.available || disabled}
                                        onMouseEnter={() => tool.available && setActiveIndex(index)}
                                        onClick={() => choose(tool)}
                                        className={`flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition disabled:cursor-not-allowed ${
                                            active ? 'bg-indigo-50 dark:bg-indigo-950/40' : ''
                                        }`}
                                    >
                                        <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white ${
                                            tool.available ? `bg-gradient-to-br shadow-sm ${toolAccent(tool.key)}` : 'bg-gray-100 text-gray-400 dark:bg-gray-800'
                                        }`}
                                        >
                                            <Icon name={tool.icon} className="text-xs" />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className={`block text-sm font-medium ${tool.available ? 'text-gray-900 dark:text-gray-100' : 'text-gray-400'}`}>{tool.label}</span>
                                            <span className="block truncate text-xs text-gray-500 dark:text-gray-400">
                                                {tool.available ? tool.description : tool.unavailable_reason}
                                            </span>
                                        </span>
                                        {active && (
                                            <span className="flex items-center gap-1 text-[10px] text-indigo-500">
                                                {tool.has_options && tool.interaction !== 'instant' ? 'escolher' : 'executar'}
                                                <Icon name="arrow-turn-down" className="rotate-90 text-[9px]" />
                                            </span>
                                        )}
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                    {matchingSavedTools.length > 0 && onOpenSavedTool && (
                        <div className="border-t border-gray-100 p-1.5 dark:border-gray-800">
                            <p className="px-2.5 pb-1 pt-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Minhas ferramentas</p>
                            <ul className="space-y-0.5">
                                {matchingSavedTools.map((tool) => (
                                    <li key={tool.id}>
                                        <button
                                            type="button"
                                            disabled={disabled}
                                            onClick={() => onOpenSavedTool(tool.id)}
                                            className="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-violet-50 disabled:cursor-not-allowed dark:hover:bg-violet-950/40"
                                        >
                                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-300">
                                                <Icon name="screwdriver-wrench" className="text-xs" />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{tool.name}</span>
                                                <span className="block truncate text-xs text-gray-500 dark:text-gray-400">
                                                    {tool.is_owner
                                                        ? (tool.visibility === 'company' ? 'Sua · compartilhada com a empresa' : 'Só você vê')
                                                        : `Compartilhada por ${tool.owner_name ?? 'um colega'}`}
                                                </span>
                                            </span>
                                            <Icon name="arrow-up-right-from-square" className="text-[10px] text-gray-400" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    </>
                )}
            </div>

            {! step && (
                <div className="flex items-center gap-3 border-t border-gray-100 px-3 py-1.5 text-[10px] text-gray-400 dark:border-gray-800">
                    <span><kbd className="font-sans font-semibold">↑↓</kbd> navegar</span>
                    <span><kbd className="font-sans font-semibold">Enter</kbd> executar</span>
                    <span className="ml-auto">nada é gravado sem a sua confirmação</span>
                </div>
            )}
        </div>
    );
}
