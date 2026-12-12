import { expandEnabledModules } from '@/config/companyModules';

/**
 * Peças visuais do assistente de primeiros passos: trilha lateral, cabeçalho de etapa e cartões de intenção.
 */

const STEP_DEFINITIONS = {
    branch: { label: 'Sua empresa', hint: 'Dados fiscais da matriz', icon: 'building' },
    intents: { label: 'O que você faz', hint: 'Monta o menu e os perfis', icon: 'layer-group' },
    warehouse: { label: 'Estoque', hint: 'Depósito principal', icon: 'warehouse' },
    fiscal: { label: 'Notas fiscais', hint: 'Certificado e CSC (opcional)', icon: 'file-invoice' },
    promo: { label: 'Diferenciais de IA', hint: 'Três recursos exclusivos', icon: 'wand-magic-sparkles' },
};

const STOCK_DRIVERS = ['sales', 'rentals', 'purchases', 'stock'];
const FISCAL_MODULES = ['nfe', 'nfce', 'nfse'];

/**
 * Sequência de etapas conforme os módulos escolhidos (estoque e fiscal só aparecem quando fazem sentido).
 *
 * @param {string[]} modules
 * @returns {string[]}
 */
export function onboardingStepKeys(modules = []) {
    const expanded = expandEnabledModules(modules);
    const keys = ['branch', 'intents'];

    if (expanded.some((module) => STOCK_DRIVERS.includes(module))) {
        keys.push('warehouse');
    }

    if (expanded.some((module) => FISCAL_MODULES.includes(module))) {
        keys.push('fiscal');
    }

    keys.push('promo');

    return keys;
}

export function OnboardingRail({ stepKeys, currentStep, companyName }) {
    const currentIndex = Math.max(0, stepKeys.indexOf(currentStep));
    const progress = Math.round((currentIndex / Math.max(1, stepKeys.length - 1)) * 100);

    return (
        <aside className="relative hidden w-72 shrink-0 flex-col overflow-hidden bg-slate-950 text-white md:flex">
            <div className="pointer-events-none absolute -left-24 -top-24 h-72 w-72 rounded-full bg-indigo-600/30 blur-3xl" />
            <div className="pointer-events-none absolute -bottom-28 -right-20 h-72 w-72 rounded-full bg-fuchsia-600/20 blur-3xl" />
            <div
                className="pointer-events-none absolute inset-0 opacity-[0.07]"
                style={{
                    backgroundImage: 'radial-gradient(circle at 1px 1px, white 1px, transparent 0)',
                    backgroundSize: '22px 22px',
                }}
            />

            <div className="relative flex items-center gap-3 px-6 pt-7">
                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-fuchsia-500 shadow-lg shadow-indigo-900/50">
                    <i className="fa-solid fa-cube text-base" aria-hidden />
                </span>
                <div className="min-w-0">
                    <p className="text-sm font-semibold tracking-tight">Gestão Hub</p>
                    <p className="truncate text-xs text-slate-400">{companyName || 'Configuração inicial'}</p>
                </div>
            </div>

            <nav className="relative mt-9 flex-1 px-4" aria-label="Etapas da configuração">
                <ol className="space-y-1">
                    {stepKeys.map((key, index) => {
                        const definition = STEP_DEFINITIONS[key];
                        const done = index < currentIndex;
                        const current = index === currentIndex;
                        const isLast = index === stepKeys.length - 1;

                        return (
                            <li key={key} className="relative" aria-current={current ? 'step' : undefined}>
                                {!isLast && (
                                    <span
                                        className={`absolute left-[1.45rem] top-11 h-[calc(100%-1.75rem)] w-px ${
                                            done ? 'bg-emerald-400/60' : 'bg-white/10'
                                        }`}
                                        aria-hidden
                                    />
                                )}
                                <div
                                    className={`flex items-start gap-3 rounded-xl px-2.5 py-2.5 transition ${
                                        current ? 'bg-white/10 ring-1 ring-white/15' : ''
                                    }`}
                                >
                                    <span
                                        className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs transition ${
                                            done
                                                ? 'bg-emerald-500 text-white'
                                                : current
                                                  ? 'bg-white text-slate-900 shadow-lg shadow-indigo-500/30'
                                                  : 'bg-white/5 text-slate-500 ring-1 ring-white/10'
                                        }`}
                                    >
                                        <i className={`fa-solid fa-${done ? 'check' : definition.icon}`} aria-hidden />
                                    </span>
                                    <span className="min-w-0 pt-0.5">
                                        <span
                                            className={`block text-sm font-medium ${
                                                current ? 'text-white' : done ? 'text-slate-300' : 'text-slate-500'
                                            }`}
                                        >
                                            {definition.label}
                                        </span>
                                        <span className="block text-xs text-slate-500">{definition.hint}</span>
                                    </span>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            </nav>

            <div className="relative space-y-3 px-6 pb-7">
                <div>
                    <div className="flex items-center justify-between text-xs text-slate-400">
                        <span>Progresso</span>
                        <span className="font-semibold text-white">{progress}%</span>
                    </div>
                    <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-white/10">
                        <div
                            className="h-full rounded-full bg-gradient-to-r from-indigo-400 via-violet-400 to-fuchsia-400 transition-all duration-700"
                            style={{ width: `${Math.max(progress, 4)}%` }}
                        />
                    </div>
                </div>
                <p className="flex items-start gap-2 text-xs leading-relaxed text-slate-400">
                    <i className="fa-solid fa-shield-halved mt-0.5 text-emerald-400" aria-hidden />
                    Leva poucos minutos. Tudo pode ser ajustado depois em Configurações.
                </p>
            </div>
        </aside>
    );
}

/**
 * Progresso compacto para telas pequenas (a trilha lateral some).
 */
export function OnboardingMobileProgress({ stepKeys, currentStep }) {
    const currentIndex = Math.max(0, stepKeys.indexOf(currentStep));
    const definition = STEP_DEFINITIONS[currentStep] ?? STEP_DEFINITIONS.branch;

    return (
        <div className="border-b border-gray-100 bg-slate-950 px-5 py-4 text-white dark:border-gray-800 md:hidden">
            <p className="text-xs text-slate-400">
                Etapa {currentIndex + 1} de {stepKeys.length}
            </p>
            <p className="text-sm font-semibold">{definition.label}</p>
            <div className="mt-2 flex gap-1">
                {stepKeys.map((key, index) => (
                    <span
                        key={key}
                        className={`h-1 flex-1 rounded-full ${index <= currentIndex ? 'bg-indigo-400' : 'bg-white/15'}`}
                    />
                ))}
            </div>
        </div>
    );
}

export function OnboardingStepHeader({ eyebrow, title, description, icon }) {
    return (
        <header className="flex items-start gap-4">
            {icon && (
                <span className="hidden h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-50 to-violet-100 text-lg text-indigo-600 ring-1 ring-indigo-100 dark:from-indigo-950 dark:to-violet-950 dark:text-indigo-300 dark:ring-indigo-900 sm:flex">
                    <i className={`fa-solid fa-${icon}`} aria-hidden />
                </span>
            )}
            <div className="min-w-0">
                {eyebrow && (
                    <p className="text-xs font-semibold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">{eyebrow}</p>
                )}
                <h2 className="mt-1 text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">{title}</h2>
                {description && (
                    <p className="mt-1.5 max-w-2xl text-sm leading-relaxed text-gray-500 dark:text-gray-400">{description}</p>
                )}
            </div>
        </header>
    );
}

export function OnboardingSection({ title, icon, children, aside = null }) {
    return (
        <section className="rounded-2xl border border-gray-200/80 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900/60">
            <div className="mb-4 flex items-center justify-between gap-3">
                <h3 className="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-gray-100">
                    {icon && <i className={`fa-solid fa-${icon} text-gray-400`} aria-hidden />}
                    {title}
                </h3>
                {aside}
            </div>
            {children}
        </section>
    );
}

export function OnboardingFooter({ children }) {
    return (
        <footer className="flex flex-col-reverse gap-2 border-t border-gray-100 bg-gray-50/80 px-6 py-4 backdrop-blur dark:border-gray-800 dark:bg-gray-950/60 sm:flex-row sm:items-center sm:justify-between sm:px-8">
            {children}
        </footer>
    );
}

const INTENT_PRESENTATION = {
    sales: {
        icon: 'cash-register',
        tone: 'violet',
        includes: ['Orçamentos', 'Vendas', 'Trocas e devoluções', 'PDV balcão'],
    },
    rentals: {
        icon: 'truck-ramp-box',
        tone: 'sky',
        includes: ['Contratos', 'Disponibilidade', 'Reservas e envios', 'Retornos e vistorias', 'Equipamentos'],
    },
    purchases: {
        icon: 'cart-shopping',
        tone: 'amber',
        includes: ['Cotações de compra', 'Pedidos de compra', 'Posição de estoque'],
    },
    financial: {
        icon: 'coins',
        tone: 'emerald',
        includes: ['Contas a receber', 'Contas a pagar', 'Fluxo de caixa', 'DRE e conciliação'],
    },
    fiscal: { icon: 'file-invoice', tone: 'rose', includes: [] },
    support: { icon: 'headset', tone: 'indigo', includes: [] },
};

const CHILD_HINTS = {
    nfe: 'Venda e remessa de produtos',
    nfce: 'Cupom no varejo e no PDV',
    nfse: 'Prestação de serviços',
    tickets: 'Chamados com SLA',
    service_orders: 'OS e manutenção',
    field: 'Técnicos com app no celular',
};

const TONES = {
    violet: { icon: 'from-violet-500 to-indigo-500', ring: 'ring-violet-500', soft: 'bg-violet-50 dark:bg-violet-950/30' },
    sky: { icon: 'from-sky-500 to-cyan-500', ring: 'ring-sky-500', soft: 'bg-sky-50 dark:bg-sky-950/30' },
    amber: { icon: 'from-amber-500 to-orange-500', ring: 'ring-amber-500', soft: 'bg-amber-50 dark:bg-amber-950/30' },
    emerald: { icon: 'from-emerald-500 to-teal-500', ring: 'ring-emerald-500', soft: 'bg-emerald-50 dark:bg-emerald-950/30' },
    rose: { icon: 'from-rose-500 to-pink-500', ring: 'ring-rose-500', soft: 'bg-rose-50 dark:bg-rose-950/30' },
    indigo: { icon: 'from-indigo-500 to-blue-500', ring: 'ring-indigo-500', soft: 'bg-indigo-50 dark:bg-indigo-950/30' },
};

function cardIsActive(card) {
    return card.children?.length ? card.children.some((child) => child.checked) : Boolean(card.checked);
}

export function IntentCard({ card, onToggle }) {
    const presentation = INTENT_PRESENTATION[card.key] ?? { icon: 'circle', tone: 'indigo', includes: [] };
    const tone = TONES[presentation.tone] ?? TONES.indigo;
    const active = cardIsActive(card);
    const hasChildren = Boolean(card.children?.length);

    const header = (
        <>
            <div className="flex items-start justify-between gap-3">
                <span
                    className={`flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-md transition ${tone.icon} ${
                        active ? 'scale-100' : 'opacity-80 grayscale-[35%]'
                    }`}
                >
                    <i className={`fa-solid fa-${presentation.icon}`} aria-hidden />
                </span>
                {!hasChildren && (
                    <span
                        className={`flex h-6 w-6 items-center justify-center rounded-full border text-[11px] transition ${
                            active
                                ? 'border-transparent bg-indigo-600 text-white'
                                : 'border-gray-300 text-transparent dark:border-gray-600'
                        }`}
                        aria-hidden
                    >
                        <i className="fa-solid fa-check" />
                    </span>
                )}
            </div>
            <p className="mt-3 text-base font-semibold text-gray-900 dark:text-white">{card.label}</p>
            <p className="mt-0.5 text-sm leading-relaxed text-gray-500 dark:text-gray-400">{card.description}</p>
            {presentation.includes.length > 0 && (
                <ul className="mt-3 flex flex-wrap gap-1.5">
                    {presentation.includes.map((item) => (
                        <li
                            key={item}
                            className={`rounded-md px-2 py-0.5 text-[11px] font-medium ${
                                active ? `${tone.soft} text-gray-700 dark:text-gray-200` : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400'
                            }`}
                        >
                            {item}
                        </li>
                    ))}
                </ul>
            )}
        </>
    );

    const frame = `group relative flex h-full flex-col rounded-2xl border bg-white p-5 text-left shadow-sm transition-all duration-200 dark:bg-gray-900 ${
        active
            ? `border-transparent ring-2 ${tone.ring} shadow-lg`
            : 'border-gray-200 hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-md dark:border-gray-800 dark:hover:border-gray-700'
    }`;

    if (!hasChildren) {
        return (
            <button type="button" className={frame} aria-pressed={active} onClick={() => onToggle(card.key)}>
                {header}
            </button>
        );
    }

    return (
        <div className={frame}>
            {header}
            <div className="mt-4 grid gap-2" role="group" aria-label={card.label}>
                {card.children.map((child) => (
                    <button
                        key={child.key}
                        type="button"
                        aria-pressed={Boolean(child.checked)}
                        onClick={() => onToggle(card.key, child.key)}
                        className={`flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 text-left transition ${
                            child.checked
                                ? 'border-indigo-200 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950/40'
                                : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/60'
                        }`}
                    >
                        <span className="min-w-0">
                            <span className="block text-sm font-medium text-gray-800 dark:text-gray-100">{child.label}</span>
                            {CHILD_HINTS[child.key] && (
                                <span className="block text-xs text-gray-500 dark:text-gray-400">{CHILD_HINTS[child.key]}</span>
                            )}
                        </span>
                        <span
                            className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition ${
                                child.checked ? 'bg-indigo-600' : 'bg-gray-200 dark:bg-gray-700'
                            }`}
                            aria-hidden
                        >
                            <span
                                className={`inline-block h-4 w-4 rounded-full bg-white shadow transition ${
                                    child.checked ? 'translate-x-4' : 'translate-x-0.5'
                                }`}
                            />
                        </span>
                    </button>
                ))}
            </div>
        </div>
    );
}

/**
 * Resumo ao vivo da escolha: áreas no menu e perfis de acesso que serão criados.
 */
export function IntentSummary({ modules, moduleRoles = [] }) {
    const expanded = expandEnabledModules(modules);
    const stockImplied = !modules.includes('stock') && expanded.includes('stock');
    const roles = moduleRoles.filter((role) => role.modules.some((module) => expanded.includes(module)));

    if (expanded.length === 0) {
        return (
            <div className="flex items-center gap-3 rounded-2xl border border-dashed border-gray-300 px-5 py-4 text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
                <i className="fa-regular fa-hand-pointer text-lg text-gray-400" aria-hidden />
                Escolha ao menos uma área para montarmos o seu menu.
            </div>
        );
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-50/80 via-white to-violet-50/60 dark:border-indigo-900/60 dark:from-indigo-950/40 dark:via-gray-900 dark:to-violet-950/30">
            <div className="grid gap-4 p-5 sm:grid-cols-2">
                <div>
                    <p className="text-xs font-semibold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">
                        Seu menu
                    </p>
                    <p className="mt-1 text-sm text-gray-700 dark:text-gray-200">
                        <span className="text-2xl font-semibold text-gray-900 dark:text-white">{expanded.length}</span>{' '}
                        {expanded.length === 1 ? 'área habilitada' : 'áreas habilitadas'}
                    </p>
                    {stockImplied && (
                        <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            <i className="fa-solid fa-circle-info mr-1" aria-hidden />
                            Estoque entra junto, porque vendas, locação e compras movimentam itens.
                        </p>
                    )}
                </div>
                <div>
                    <p className="text-xs font-semibold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">
                        Perfis de acesso prontos
                    </p>
                    {roles.length > 0 ? (
                        <ul className="mt-2 flex flex-wrap gap-1.5">
                            <li className="rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-medium text-white dark:bg-white dark:text-slate-900">
                                <i className="fa-solid fa-crown mr-1 text-amber-400 dark:text-amber-500" aria-hidden />
                                Administrador
                            </li>
                            {roles.map((role) => (
                                <li
                                    key={role.label}
                                    className="rounded-full bg-white px-2.5 py-1 text-[11px] font-medium text-gray-700 ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700"
                                >
                                    {role.label}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-2 text-xs text-gray-500">Administrador com acesso total.</p>
                    )}
                </div>
            </div>
        </div>
    );
}
