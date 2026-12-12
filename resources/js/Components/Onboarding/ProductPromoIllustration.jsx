import { useEffect, useState } from 'react';

/**
 * Avança um contador cíclico de fases para animar as cenas (pausa se o usuário prefere menos movimento).
 *
 * @param {number} totalPhases
 * @param {number} intervalMs
 */
function useScenePhase(totalPhases, intervalMs = 1700) {
    const [phase, setPhase] = useState(0);

    useEffect(() => {
        const prefersReducedMotion =
            typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

        if (prefersReducedMotion) {
            setPhase(totalPhases - 1);

            return undefined;
        }

        const timer = window.setInterval(() => setPhase((current) => (current + 1) % totalPhases), intervalMs);

        return () => window.clearInterval(timer);
    }, [intervalMs, totalPhases]);

    return phase;
}

/**
 * Revela o texto caractere a caractere enquanto `active` estiver ligado.
 *
 * @param {string} text
 * @param {boolean} active
 */
function useTypewriter(text, active) {
    const [visibleLength, setVisibleLength] = useState(active ? 0 : text.length);

    useEffect(() => {
        if (!active) {
            setVisibleLength(text.length);

            return undefined;
        }

        setVisibleLength(0);
        const timer = window.setInterval(() => {
            setVisibleLength((current) => {
                if (current >= text.length) {
                    window.clearInterval(timer);

                    return current;
                }

                return current + 2;
            });
        }, 28);

        return () => window.clearInterval(timer);
    }, [active, text]);

    return text.slice(0, visibleLength);
}

function WindowChrome({ title, children }) {
    return (
        <div className="overflow-hidden rounded-xl border border-white/10 bg-slate-900/80 shadow-2xl shadow-black/40 ring-1 ring-white/5 backdrop-blur">
            <div className="flex items-center gap-1.5 border-b border-white/10 bg-slate-950/60 px-3 py-2">
                <span className="h-2 w-2 rounded-full bg-rose-400/80" />
                <span className="h-2 w-2 rounded-full bg-amber-300/80" />
                <span className="h-2 w-2 rounded-full bg-emerald-400/80" />
                <span className="ml-2 truncate text-[10px] font-medium text-slate-400">{title}</span>
            </div>
            {children}
        </div>
    );
}

const CONSTRUTOR_PROMPT = 'Quero um painel de faturamento por mês, com ticket médio e os 5 maiores clientes.';
const CONSTRUTOR_BARS = [38, 52, 45, 63, 58, 74, 69, 88];
const CONSTRUTOR_CLIENTS = [
    ['Construtora Horizonte', '18%'],
    ['Eventos Prime', '14%'],
    ['Agro Vale Verde', '11%'],
];

function ConstrutorScene() {
    const phase = useScenePhase(5, 1900);
    const typedPrompt = useTypewriter(CONSTRUTOR_PROMPT, phase === 0);
    const built = phase >= 2;

    return (
        <div className="grid gap-3 sm:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">
            <WindowChrome title="Construtor · conversa">
                <div className="flex min-h-[13rem] flex-col gap-2 p-3 text-[11px] leading-snug">
                    <div className="ml-auto max-w-[92%] rounded-2xl rounded-br-sm bg-violet-600 px-3 py-2 text-white shadow">
                        {typedPrompt}
                        {phase === 0 && <span className="ml-0.5 inline-block h-3 w-px animate-pulse bg-white align-middle" />}
                    </div>
                    {phase >= 1 && (
                        <div className="max-w-[92%] rounded-2xl rounded-bl-sm bg-slate-800 px-3 py-2 text-slate-200">
                            {phase === 1 ? (
                                <span className="inline-flex items-center gap-1.5 text-slate-400">
                                    <i className="fa-solid fa-microchip motion-safe:animate-pulse" aria-hidden />
                                    Lendo a estrutura dos seus dados…
                                </span>
                            ) : (
                                <>
                                    <span className="font-semibold text-violet-300">Pronto!</span> Montei 3 indicadores, um
                                    gráfico mensal e o ranking de clientes.
                                </>
                            )}
                        </div>
                    )}
                    {phase >= 3 && (
                        <div className="ml-auto max-w-[92%] rounded-2xl rounded-br-sm bg-violet-600/80 px-3 py-2 text-white">
                            Agora agrupe por filial.
                        </div>
                    )}
                    <div className="mt-auto flex items-center gap-2 rounded-lg border border-white/10 bg-slate-950/60 px-2.5 py-1.5 text-slate-500">
                        <i className="fa-solid fa-wand-magic-sparkles text-violet-400" aria-hidden />
                        Descreva a tela que você precisa…
                    </div>
                </div>
            </WindowChrome>

            <WindowChrome title="Preview · Faturamento mensal">
                <div className="relative min-h-[13rem] p-3">
                    <div className={`space-y-2.5 transition-all duration-700 ${built ? 'opacity-100' : 'translate-y-2 opacity-20 blur-[2px]'}`}>
                        <div className="grid grid-cols-3 gap-2">
                            {[
                                ['Faturamento', 'R$ 482 mil', 'text-violet-300'],
                                ['Ticket médio', 'R$ 3.940', 'text-sky-300'],
                                ['Crescimento', '+12,4%', 'text-emerald-300'],
                            ].map(([label, value, color]) => (
                                <div key={label} className="rounded-lg bg-white/5 p-2 ring-1 ring-white/10">
                                    <p className="text-[9px] uppercase tracking-wide text-slate-400">{label}</p>
                                    <p className={`mt-0.5 text-xs font-bold ${color}`}>{value}</p>
                                </div>
                            ))}
                        </div>
                        <div className="flex gap-2">
                            <div className="flex h-24 flex-1 items-end gap-1 rounded-lg bg-white/5 p-2 ring-1 ring-white/10">
                                {CONSTRUTOR_BARS.map((height, index) => (
                                    <span
                                        key={index}
                                        className="flex-1 rounded-t bg-gradient-to-t from-violet-600 to-fuchsia-400 transition-all duration-700 ease-out"
                                        style={{ height: built ? `${height}%` : '6%', transitionDelay: `${index * 60}ms` }}
                                    />
                                ))}
                            </div>
                            <div className="w-[42%] space-y-1.5 rounded-lg bg-white/5 p-2 ring-1 ring-white/10">
                                <p className="text-[9px] uppercase tracking-wide text-slate-400">Top clientes</p>
                                {CONSTRUTOR_CLIENTS.map(([name, share]) => (
                                    <div key={name} className="flex items-center justify-between gap-1 text-[10px] text-slate-200">
                                        <span className="truncate">{name}</span>
                                        <span className="font-semibold text-violet-300">{share}</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                    <div
                        className={`absolute bottom-3 right-3 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[10px] font-semibold shadow-lg transition-all duration-500 ${
                            phase >= 4
                                ? 'bg-emerald-500 text-white shadow-emerald-500/30'
                                : 'bg-white/10 text-slate-300'
                        }`}
                    >
                        <i className={`fa-solid ${phase >= 4 ? 'fa-circle-check' : 'fa-bullhorn'}`} aria-hidden />
                        {phase >= 4 ? 'Publicado no menu' : 'Publicar no menu'}
                    </div>
                </div>
            </WindowChrome>
        </div>
    );
}

const AGENT_NODES = [
    { icon: 'bolt', label: 'Gatilho', detail: 'Título venceu há 3 dias', tone: 'from-amber-400 to-orange-500' },
    { icon: 'diagram-project', label: 'Fluxo', detail: 'Todo dia · 08:00', tone: 'from-sky-400 to-indigo-500' },
    { icon: 'robot', label: 'Agente Cobrador', detail: 'Autonomia: corrigir', tone: 'from-fuchsia-500 to-violet-600' },
    { icon: 'paper-plane', label: 'Ação', detail: 'Aviso + tarefa criada', tone: 'from-emerald-400 to-teal-500' },
];

const AGENT_AUDIT = [
    ['08:00', 'Cobrador', '7 títulos analisados, 3 clientes avisados'],
    ['08:02', 'Locação perto do fim', '2 contratos vencem em 5 dias'],
    ['08:05', 'Resumo da manhã', 'Enviado para a diretoria'],
];

function AgentsScene() {
    const phase = useScenePhase(AGENT_NODES.length + 1, 1300);

    return (
        <div className="space-y-3">
            <WindowChrome title="Central de agentes · fluxo “Cobrança diária”">
                <div className="grid grid-cols-2 gap-2 p-3 sm:grid-cols-4 sm:gap-0">
                    {AGENT_NODES.map((node, index) => {
                        const active = phase === index;
                        const done = phase > index;

                        return (
                            <div key={node.label} className="flex items-center">
                                <div
                                    className={`relative flex-1 rounded-xl p-2.5 ring-1 transition-all duration-500 ${
                                        active
                                            ? 'scale-[1.04] bg-white/10 ring-fuchsia-400/70 shadow-lg shadow-fuchsia-500/20'
                                            : done
                                              ? 'bg-white/5 ring-emerald-400/40'
                                              : 'bg-white/5 ring-white/10'
                                    }`}
                                >
                                    {active && (
                                        <span className="absolute -right-1 -top-1 flex h-3 w-3">
                                            <span className="absolute inline-flex h-full w-full rounded-full bg-fuchsia-400 opacity-75 motion-safe:animate-ping" />
                                            <span className="relative inline-flex h-3 w-3 rounded-full bg-fuchsia-400" />
                                        </span>
                                    )}
                                    <span
                                        className={`flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-br text-xs text-white ${node.tone}`}
                                    >
                                        <i className={`fa-solid fa-${done ? 'check' : node.icon}`} aria-hidden />
                                    </span>
                                    <p className="mt-1.5 text-[11px] font-semibold text-white">{node.label}</p>
                                    <p className="text-[10px] leading-tight text-slate-400">{node.detail}</p>
                                </div>
                                {index < AGENT_NODES.length - 1 && (
                                    <div className="relative mx-1 hidden h-0.5 w-5 overflow-hidden rounded bg-white/10 sm:block">
                                        <span
                                            className={`absolute inset-y-0 left-0 bg-fuchsia-400 transition-all duration-700 ${
                                                done ? 'w-full' : 'w-0'
                                            }`}
                                        />
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            </WindowChrome>

            <WindowChrome title="Auditoria · hoje">
                <ul className="divide-y divide-white/5 px-3 py-1">
                    {AGENT_AUDIT.map(([time, agent, result], index) => (
                        <li
                            key={time}
                            className={`flex items-center gap-2 py-1.5 text-[10px] transition-opacity duration-500 ${
                                phase >= AGENT_NODES.length || index > 0 ? 'opacity-100' : 'opacity-40'
                            }`}
                        >
                            <i className="fa-solid fa-circle-check text-emerald-400" aria-hidden />
                            <span className="font-mono text-slate-500">{time}</span>
                            <span className="font-semibold text-fuchsia-200">{agent}</span>
                            <span className="truncate text-slate-300">{result}</span>
                        </li>
                    ))}
                </ul>
            </WindowChrome>
        </div>
    );
}

const IMPLANTER_PROPOSALS = [
    { icon: 'users', label: 'Clientes e fornecedores', count: '312' },
    { icon: 'box', label: 'Produtos com NCM', count: '1.084' },
    { icon: 'scale-balanced', label: 'Regras fiscais', count: '18' },
    { icon: 'credit-card', label: 'Formas de pagamento', count: '6' },
];

function ImplanterScene() {
    const phase = useScenePhase(IMPLANTER_PROPOSALS.length + 3, 1250);
    const progress = phase === 0 ? 8 : phase === 1 ? 64 : 100;
    const approvedCount = Math.max(0, phase - 2);
    const ready = approvedCount >= IMPLANTER_PROPOSALS.length;

    return (
        <div className="grid gap-3 sm:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
            <WindowChrome title="Implantação · envio de XML">
                <div className="flex min-h-[13rem] flex-col gap-3 p-3">
                    <div className="flex flex-1 flex-col items-center justify-center rounded-lg border border-dashed border-sky-400/40 bg-sky-400/5 p-3 text-center">
                        <div className="relative h-10 w-12">
                            {[0, 1, 2].map((offset) => (
                                <span
                                    key={offset}
                                    className="absolute flex h-9 w-7 items-center justify-center rounded bg-white/90 text-[8px] font-bold text-sky-700 shadow"
                                    style={{ left: offset * 8, top: offset * -3, transform: `rotate(${(offset - 1) * 7}deg)` }}
                                >
                                    XML
                                </span>
                            ))}
                        </div>
                        <p className="mt-2 text-[11px] font-semibold text-white">notas-2023-2025.zip</p>
                        <p className="text-[10px] text-slate-400">NF-e e NFC-e emitidas e recebidas</p>
                    </div>
                    <div>
                        <div className="flex justify-between text-[10px] text-slate-400">
                            <span>{progress < 100 ? 'Interpretando notas…' : '4.236 notas analisadas'}</span>
                            <span className="font-semibold text-sky-300">{progress}%</span>
                        </div>
                        <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-white/10">
                            <div
                                className="h-full rounded-full bg-gradient-to-r from-sky-400 to-cyan-300 transition-all duration-1000 ease-out"
                                style={{ width: `${progress}%` }}
                            />
                        </div>
                    </div>
                </div>
            </WindowChrome>

            <WindowChrome title="Propostas para sua aprovação">
                <div className="flex min-h-[13rem] flex-col gap-1.5 p-3">
                    {IMPLANTER_PROPOSALS.map((proposal, index) => {
                        const approved = index < approvedCount;
                        const visible = phase >= 2;

                        return (
                            <div
                                key={proposal.label}
                                className={`flex items-center gap-2 rounded-lg px-2.5 py-1.5 ring-1 transition-all duration-500 ${
                                    approved ? 'bg-emerald-400/10 ring-emerald-400/40' : 'bg-white/5 ring-white/10'
                                } ${visible ? 'opacity-100' : 'translate-x-2 opacity-0'}`}
                                style={{ transitionDelay: visible && !approved ? `${index * 80}ms` : '0ms' }}
                            >
                                <i className={`fa-solid fa-${proposal.icon} w-4 text-center text-[11px] text-sky-300`} aria-hidden />
                                <span className="flex-1 truncate text-[11px] text-slate-200">{proposal.label}</span>
                                <span className="text-[11px] font-bold text-white">{proposal.count}</span>
                                <span
                                    className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[9px] font-semibold ${
                                        approved ? 'bg-emerald-500 text-white' : 'bg-white/10 text-slate-300'
                                    }`}
                                >
                                    <i className={`fa-solid ${approved ? 'fa-check' : 'fa-hourglass-half'}`} aria-hidden />
                                    {approved ? 'Aprovado' : 'Revisar'}
                                </span>
                            </div>
                        );
                    })}
                    <div
                        className={`mt-auto flex items-center justify-center gap-2 rounded-lg py-2 text-[11px] font-semibold transition-all duration-500 ${
                            ready ? 'bg-gradient-to-r from-emerald-500 to-teal-500 text-white shadow-lg shadow-emerald-500/25' : 'bg-white/5 text-slate-500'
                        }`}
                    >
                        <i className={`fa-solid ${ready ? 'fa-flag-checkered' : 'fa-list-check'}`} aria-hidden />
                        {ready ? 'Empresa pronta para operar' : 'Checklist de prontidão'}
                    </div>
                </div>
            </WindowChrome>
        </div>
    );
}

const SCENES = {
    construtor: ConstrutorScene,
    agents: AgentsScene,
    implanter: ImplanterScene,
};

const BACKDROPS = {
    violet: 'from-slate-950 via-violet-950 to-indigo-950',
    fuchsia: 'from-slate-950 via-fuchsia-950 to-violet-950',
    sky: 'from-slate-950 via-sky-950 to-indigo-950',
};

const GLOWS = {
    violet: 'bg-violet-500/30',
    fuchsia: 'bg-fuchsia-500/25',
    sky: 'bg-sky-500/25',
};

/**
 * Cena animada que simula a tela real do recurso (dados fictícios, só ilustrativos).
 *
 * @param {{ marketing: import('@/config/productPromoMarketing').ProductPromoMarketing }} props
 */
export default function ProductPromoIllustration({ marketing }) {
    const Scene = SCENES[marketing.key];

    if (!Scene) {
        return null;
    }

    const accent = marketing.accent ?? 'violet';

    return (
        <figure
            className={`relative overflow-hidden rounded-2xl bg-gradient-to-br p-3 sm:p-5 ${BACKDROPS[accent] ?? BACKDROPS.violet}`}
            aria-label={`Demonstração animada: ${marketing.headline}`}
        >
            <div className={`pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full blur-3xl ${GLOWS[accent] ?? GLOWS.violet}`} />
            <div className="pointer-events-none absolute -bottom-24 -left-10 h-48 w-48 rounded-full bg-indigo-500/20 blur-3xl" />
            <div className="relative">
                <Scene />
            </div>
            <figcaption className="relative mt-3 text-center text-[10px] text-slate-400">
                Simulação ilustrativa com dados fictícios
            </figcaption>
        </figure>
    );
}
