import Icon from '@/Components/Icon';
import ShowActionBar from '@/Components/RecordShow/ShowActionBar';
import { resolveShowTheme } from '@/Components/RecordShow/themes';

function HeroFacts({ facts }) {
    const items = (facts ?? []).filter((fact) => fact && fact.value !== undefined);

    if (items.length === 0) {
        return null;
    }

    return (
        <dl className="relative grid grid-cols-2 last:rounded-b-2xl border-t border-black/5 bg-white/60 backdrop-blur-sm sm:grid-cols-3 lg:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] dark:border-white/5 dark:bg-gray-950/40">
            {items.map((fact) => (
                <div
                    key={fact.label}
                    className="min-w-0 border-b border-r border-black/5 px-5 py-3 last:border-r-0 dark:border-white/5 lg:border-b-0"
                >
                    <dt className="flex items-center gap-1.5 text-[11px] font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        {fact.icon && <Icon name={fact.icon} className="text-[10px] text-gray-400 dark:text-gray-500" />}
                        <span className="truncate">{fact.label}</span>
                    </dt>
                    <dd
                        className={`mt-1 truncate text-sm font-semibold ${fact.className ?? 'text-gray-900 dark:text-gray-100'} ${fact.mono ? 'font-mono text-xs' : ''}`}
                        title={typeof fact.value === 'string' ? fact.value : undefined}
                    >
                        {fact.value ?? '—'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * Capa das telas de detalhe: ícone, tipo, identificação, situação e valor principal; abaixo, a faixa de
 * fatos-chave e a barra de ações (uma principal, até duas secundárias e o restante em "Mais ações").
 *
 * `actions` aceita a lista estruturada (recomendado, ver ShowActionBar) ou nós React prontos (legado).
 */
export default function RecordShowHero({
    theme = 'open',
    icon = null,
    eyebrow = null,
    eyebrowIcon = null,
    title,
    subtitle = null,
    meta = [],
    badge = null,
    chips = [],
    amount = null,
    amountLabel = null,
    amountHint = null,
    amountHintClassName = '',
    progress = null,
    facts = [],
    actions = null,
}) {
    const visual = resolveShowTheme(theme);
    const leadingIcon = icon ?? eyebrowIcon;
    const metaItems = (meta ?? []).filter(Boolean);
    const structuredActions = Array.isArray(actions);
    const hasActions = structuredActions ? actions.filter(Boolean).length > 0 : Boolean(actions);

    return (
        <section className={`relative rounded-2xl border bg-gradient-to-br shadow-sm ${visual.shell}`}>
            <div className="pointer-events-none absolute inset-0 overflow-hidden rounded-2xl">
                <div className={`absolute inset-x-0 top-0 h-1 ${visual.bar}`} />
                <div className={`absolute -right-20 -top-24 h-64 w-64 rounded-full bg-gradient-to-br ${visual.glow} blur-3xl`} />
            </div>

            <div className="relative flex flex-wrap items-start gap-4 px-5 pb-5 pt-6 sm:px-6">
                {leadingIcon && (
                    <span className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl shadow-lg ${visual.iconWrap}`}>
                        <Icon name={leadingIcon} className="text-lg" />
                    </span>
                )}

                <div className="min-w-0 flex-1">
                    {(eyebrow || chips.length > 0) && (
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                            {eyebrow && (
                                <span className="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 dark:text-gray-400">
                                    {eyebrow}
                                </span>
                            )}
                            {chips.filter(Boolean).map((chip) => (
                                <span
                                    key={chip}
                                    className="rounded-md bg-white/80 px-1.5 py-0.5 text-[11px] font-medium text-gray-600 ring-1 ring-gray-200 dark:bg-gray-900/70 dark:text-gray-300 dark:ring-gray-700"
                                >
                                    {chip}
                                </span>
                            ))}
                        </div>
                    )}

                    <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1.5">
                        <h2 className="min-w-0 break-words text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                            {title}
                        </h2>
                        {badge}
                    </div>

                    {subtitle && (
                        <p className="mt-1 text-[15px] font-medium text-gray-700 dark:text-gray-200">{subtitle}</p>
                    )}
                    {metaItems.length > 0 && (
                        <div className="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-gray-500 dark:text-gray-400">
                            {metaItems.map((item, index) => (
                                <span key={index} className="inline-flex items-center gap-2">
                                    {index > 0 && <span className="h-1 w-1 rounded-full bg-gray-300 dark:bg-gray-600" aria-hidden="true" />}
                                    {item}
                                </span>
                            ))}
                        </div>
                    )}
                </div>

                {amount != null && (
                    <div className="ml-auto min-w-[10rem] text-right">
                        {amountLabel && (
                            <p className="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 dark:text-gray-400">
                                {amountLabel}
                            </p>
                        )}
                        <p className={`mt-1 text-3xl font-semibold tabular-nums tracking-tight ${visual.amount}`}>
                            {amount}
                        </p>
                        {amountHint && (
                            <p className={`mt-1 text-sm font-medium ${amountHintClassName || 'text-gray-500 dark:text-gray-400'}`}>
                                {amountHint}
                            </p>
                        )}
                    </div>
                )}

                {progress && (
                    <div className="w-full">
                        <div className="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                            <span>{progress.startLabel}</span>
                            {progress.percent != null && <span className="font-medium tabular-nums">{progress.percent}%</span>}
                            <span>{progress.endLabel}</span>
                        </div>
                        <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-white/80 ring-1 ring-black/5 dark:bg-gray-900/70 dark:ring-white/5">
                            <div
                                className={`h-full rounded-full transition-all ${visual.bar}`}
                                style={{ width: `${Math.min(100, Math.max(0, Number(progress.percent) || 0))}%` }}
                            />
                        </div>
                    </div>
                )}
            </div>

            <HeroFacts facts={facts} />

            {hasActions && (
                <div className="relative flex flex-wrap items-center gap-2 rounded-b-2xl border-t border-black/5 bg-white/70 px-5 py-3 dark:border-white/5 dark:bg-gray-950/50 sm:px-6">
                    {structuredActions ? <ShowActionBar actions={actions} /> : actions}
                </div>
            )}
        </section>
    );
}
