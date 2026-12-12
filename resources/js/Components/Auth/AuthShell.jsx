import { mountAgentNetwork } from '@/site/agentNetwork';
import { publicAsset } from '@/utils/publicAsset';
import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const glassFormStyles = [
    '[&_label]:text-white/90',
    '[&_input]:border-white/15 [&_input]:bg-white/[0.06] [&_input]:text-white',
    '[&_input]:placeholder:text-white/40 [&_input]:shadow-[inset_0_1px_3px_rgba(0,0,0,0.2)]',
    '[&_input]:hover:border-white/30',
    '[&_input:focus]:border-sky-300/70 [&_input:focus]:bg-white/[0.09]',
    '[&_input:focus]:outline [&_input:focus]:outline-2 [&_input:focus]:outline-offset-2 [&_input:focus]:outline-sky-300/60',
    '[&_input.border-red-500]:border-red-300/70 [&_input.border-red-500]:focus:border-red-200',
    '[&_.text-gray-600]:text-white/70 [&_.text-gray-700]:text-white/90',
    '[&_.text-red-600]:text-red-200',
    '[&_input[type=checkbox]]:border-white/30 [&_input[type=checkbox]]:bg-white/10',
    '[&_a.text-indigo-600]:text-sky-300 [&_a.text-indigo-600]:hover:text-white',
    '[&_button.bg-indigo-600]:bg-gradient-to-b [&_button.bg-indigo-600]:from-blue-500 [&_button.bg-indigo-600]:to-blue-700',
    '[&_button.bg-indigo-600]:shadow-[0_12px_32px_-8px_rgba(31,111,255,0.65)] [&_button.bg-indigo-600]:rounded-xl',
    '[&_.auth-password-toggle]:text-white/70 [&_.auth-password-toggle]:hover:text-white',
    '[&_.auth-password-toggle]:focus:outline [&_.auth-password-toggle]:focus:outline-2',
    '[&_.auth-password-toggle]:focus:outline-offset-2 [&_.auth-password-toggle]:focus:outline-white/80',
].join(' ');

const highlights = [
    {
        tag: 'Copiloto em cada tela',
        title: 'Pergunte. O agente responde com os dados da sua empresa.',
        text: 'Parceiros, financeiro, fiscal, estoque — cada tela tem um especialista que conhece o contexto em que você está.',
    },
    {
        tag: 'Você no controle',
        title: 'O agente propõe. Você aprova com um clique.',
        text: 'Nenhuma alteração silenciosa: toda ação passa por confirmação e fica registrada na auditoria.',
    },
    {
        tag: 'Automação agêntica',
        title: 'Rotinas que rodam sozinhas, enquanto você decide.',
        text: 'Cobranças, follow-ups e alertas executados por agentes em segundo plano, com gatilhos e filtros.',
    },
    {
        tag: 'Construtor de telas',
        title: 'Descreva o painel. A IA constrói a tela.',
        text: 'Relatórios e dashboards gerados a partir de uma frase e publicados direto no menu da empresa.',
    },
];

const headingFont = { fontFamily: "'Inter Tight', 'Figtree', ui-sans-serif, system-ui, sans-serif" };
const serifFont = { fontFamily: "'Instrument Serif', ui-serif, Georgia, serif", fontStyle: 'italic', fontWeight: 400 };

function useRotatingIndex(length, intervalMs) {
    const [index, setIndex] = useState(0);

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return undefined;
        }
        const timer = window.setInterval(() => setIndex((current) => (current + 1) % length), intervalMs);
        return () => window.clearInterval(timer);
    }, [length, intervalMs]);

    return [index, setIndex];
}

function siteUrl(suffix) {
    if (typeof window === 'undefined' || !suffix) {
        return null;
    }
    const port = window.location.port ? `:${window.location.port}` : '';
    return `${window.location.protocol}//${suffix}${port}/`;
}

/**
 * Casca das telas de autenticação: vitrine do ERP Agêntico (rede de agentes
 * animada + destaques em rotação) ao lado do formulário. Mesmo visual do site
 * institucional servido na raiz do domínio central.
 */
export default function AuthShell({ title, subtitle, children, footer = null }) {
    const canvasRef = useRef(null);
    const [active, setActive] = useRotatingIndex(highlights.length, 6000);
    const { tenancy } = usePage().props;
    const [host, setHost] = useState('');
    const [institutionalUrl, setInstitutionalUrl] = useState(null);

    useEffect(() => {
        setHost(window.location.host);
        const suffix = tenancy?.tenantDomainSuffix;
        if (suffix && window.location.hostname !== suffix) {
            setInstitutionalUrl(siteUrl(suffix));
        }
    }, [tenancy?.tenantDomainSuffix]);

    useEffect(() => {
        if (!canvasRef.current) {
            return undefined;
        }
        return mountAgentNetwork(canvasRef.current, { centerX: 0.62, centerY: 0.46, radius: 0.36, points: 140, pulses: 12, theme: 'dark' });
    }, []);

    const year = new Date().getFullYear();

    return (
        <div className="auth-showcase relative min-h-screen overflow-hidden bg-[#040814] text-slate-200" style={headingFont}>
            <div className="pointer-events-none absolute inset-0" aria-hidden>
                <div className="absolute inset-0 bg-[radial-gradient(ellipse_80%_60%_at_30%_20%,#0b1a3d_0%,#040814_65%)]" />
                <div className="auth-aurora">
                    <span />
                    <span />
                    <span />
                </div>
                <div className="auth-grid" />
            </div>

            <div className="relative grid min-h-screen lg:grid-cols-[1.15fr_0.85fr]">
                {/* Vitrine do produto */}
                <aside className="relative hidden flex-col justify-between overflow-hidden px-12 py-10 lg:flex xl:px-16">
                    <canvas
                        ref={canvasRef}
                        className="pointer-events-none absolute inset-0 h-full w-full [mask-image:linear-gradient(to_right,#000_70%,transparent)]"
                        aria-hidden
                    />
                    <div
                        className="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#040814] via-[#040814]/30 to-transparent [mask-image:linear-gradient(to_right,#000_70%,transparent)]"
                        aria-hidden
                    />

                    <div className="relative">
                        <img
                            src={publicAsset('/images/branding/gestao-hub-logo-header-dark.svg')}
                            alt="Gestão Hub — ERP Agêntico"
                            className="h-11 w-auto"
                        />
                    </div>

                    <div className="relative max-w-xl">
                        <p className="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-sky-200/90 backdrop-blur">
                            <span className="auth-live-dot" aria-hidden />
                            IA embarcada em cada tela
                        </p>
                        <h2 className="mt-6 text-5xl font-semibold leading-[1] tracking-[-0.04em] text-white xl:text-6xl">
                            O ERP que{' '}
                            <span
                                className="bg-gradient-to-r from-sky-300 via-blue-400 to-violet-400 bg-clip-text pr-1 text-transparent"
                                style={{ ...serifFont, fontSize: '1.1em' }}
                            >
                                trabalha com você.
                            </span>
                        </h2>

                        <div className="relative mt-10 min-h-[9.5rem]" aria-live="polite">
                            {highlights.map((item, index) => (
                                <div
                                    key={item.tag}
                                    className={`absolute inset-0 transition-all duration-700 ease-out ${
                                        index === active ? 'translate-y-0 opacity-100' : 'pointer-events-none translate-y-3 opacity-0'
                                    }`}
                                    aria-hidden={index !== active}
                                >
                                    <p className="text-xs font-semibold uppercase tracking-[0.2em] text-sky-300/90">{item.tag}</p>
                                    <p className="mt-3 text-2xl font-medium leading-snug tracking-tight text-white">{item.title}</p>
                                    <p className="mt-3 max-w-lg text-[15px] leading-relaxed text-slate-400">{item.text}</p>
                                </div>
                            ))}
                        </div>

                        <div className="mt-6 flex gap-2" role="tablist" aria-label="Destaques do Gestão Hub">
                            {highlights.map((item, index) => (
                                <button
                                    key={item.tag}
                                    type="button"
                                    role="tab"
                                    aria-selected={index === active}
                                    aria-label={item.tag}
                                    onClick={() => setActive(index)}
                                    className="group relative h-1.5 w-10 overflow-hidden rounded-full bg-white/10"
                                >
                                    <span
                                        className={`absolute inset-y-0 left-0 rounded-full bg-gradient-to-r from-sky-400 to-violet-400 ${
                                            index === active ? 'auth-progress' : index < active ? 'w-full opacity-40' : 'w-0'
                                        }`}
                                    />
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="relative flex flex-wrap gap-2 text-xs text-slate-400">
                        {['Locação & contratos', 'Comercial', 'Financeiro', 'Fiscal NF-e · NFS-e', 'Estoque', 'Serviços de campo'].map(
                            (module) => (
                                <span key={module} className="rounded-full border border-white/10 bg-white/[0.03] px-3 py-1.5 backdrop-blur">
                                    {module}
                                </span>
                            ),
                        )}
                    </div>
                </aside>

                {/* Formulário */}
                <main className="relative flex min-h-screen flex-col items-center justify-center px-5 py-10 sm:px-10">
                    <div className="w-full max-w-[26rem]">
                        <div className="mb-10 lg:hidden">
                            <img
                                src={publicAsset('/images/branding/gestao-hub-logo-header-dark.svg')}
                                alt="Gestão Hub — ERP Agêntico"
                                className="h-11 w-auto"
                            />
                        </div>

                        <div className="relative">
                            <div
                                className="pointer-events-none absolute -inset-8 rounded-[2.5rem] bg-gradient-to-br from-sky-500/15 via-indigo-500/5 to-violet-500/15 blur-3xl"
                                aria-hidden
                            />
                            <div className="relative overflow-hidden rounded-3xl border border-white/10 bg-gradient-to-b from-white/[0.07] to-white/[0.02] shadow-[0_1px_0_rgba(255,255,255,0.08)_inset,0_40px_80px_-30px_rgba(0,0,0,0.8)] backdrop-blur-2xl">
                                <div
                                    className="pointer-events-none absolute inset-x-10 top-0 h-px bg-gradient-to-r from-transparent via-sky-300/60 to-transparent"
                                    aria-hidden
                                />

                                <div className={`auth-glass-form relative px-7 py-9 text-white sm:px-9 ${glassFormStyles}`}>
                                    {host && (
                                        <p className="mb-6 inline-flex max-w-full items-center gap-2 truncate rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 text-[11px] text-slate-300">
                                            <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-400" aria-hidden />
                                            <span className="truncate">{host}</span>
                                        </p>
                                    )}

                                    {(title || subtitle) && (
                                        <header className="mb-7">
                                            {title && <h1 className="text-[1.75rem] font-semibold tracking-[-0.02em] text-white">{title}</h1>}
                                            {subtitle && <p className="mt-2 text-sm leading-relaxed text-slate-400">{subtitle}</p>}
                                        </header>
                                    )}

                                    {children}
                                </div>

                                {footer && <div className="relative border-t border-white/[0.07] px-7 py-4 text-white/80 sm:px-9">{footer}</div>}
                            </div>
                        </div>

                        <div className="mt-8 flex flex-col items-center gap-2 text-center text-xs text-slate-500">
                            <a href={institutionalUrl ?? '/'} className="transition hover:text-slate-300">
                                Conheça o Gestão Hub — o ERP agêntico →
                            </a>
                            <p>
                                © {year} Gestão Hub ·{' '}
                                <a href={`${institutionalUrl ?? '/'}privacidade`} className="transition hover:text-slate-300">
                                    Privacidade
                                </a>
                            </p>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    );
}
