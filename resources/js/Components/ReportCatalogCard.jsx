import Icon from '@/Components/Icon';
import { Link } from '@inertiajs/react';

const tabularShell =
    'group flex h-full min-h-[9.5rem] flex-col rounded-2xl border border-slate-200/80 bg-white p-4 text-left shadow-sm shadow-slate-200/60 transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none dark:hover:border-indigo-500';

const analyticShell =
    'group flex h-full min-h-[9.5rem] flex-col rounded-2xl border border-dashed border-slate-300/90 bg-slate-50/50 p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-amber-400/80 hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500 dark:border-slate-700 dark:bg-slate-900/60 dark:hover:border-amber-600';

const openCtaTabular =
    'mt-3 inline-flex text-sm font-semibold text-indigo-600 transition group-hover:text-indigo-700 dark:text-indigo-400 dark:group-hover:text-indigo-300';

const openCtaAnalytic =
    'mt-3 inline-flex text-sm font-semibold text-amber-700 transition group-hover:text-amber-800 dark:text-amber-400';

export default function ReportCatalogCard({
    title,
    description,
    href,
    onOpen,
    icon = 'chart-pie',
    variant = 'tabular',
    favorited = false,
    onToggleFavorite,
}) {
    const canOpen = Boolean(href) || typeof onOpen === 'function';
    const isAnalytic = variant === 'analytic';
    const cardShellClassName = isAnalytic ? analyticShell : tabularShell;
    const openCtaClassName = isAnalytic ? openCtaAnalytic : openCtaTabular;
    const iconToneClassName = isAnalytic
        ? 'flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300'
        : 'flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300';

    const body = (
        <>
            <div className="flex items-start gap-3">
                <span className={iconToneClassName} aria-hidden>
                    <Icon name={icon} className="text-lg" />
                </span>
                <div className="min-w-0 flex-1">
                    <div className="flex items-start justify-between gap-2">
                        <h2 className="font-semibold text-slate-900 dark:text-white">{title}</h2>
                        {onToggleFavorite && !isAnalytic && (
                            <button
                                type="button"
                                onClick={(e) => {
                                    e.preventDefault();
                                    e.stopPropagation();
                                    onToggleFavorite();
                                }}
                                className="shrink-0 text-slate-400 hover:text-amber-500"
                                aria-label={favorited ? 'Remover dos favoritos' : 'Favoritar'}
                            >
                                <i className={`fa-${favorited ? 'solid' : 'regular'} fa-star text-sm`} />
                            </button>
                        )}
                    </div>
                    {isAnalytic && (
                        <span className="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                            Análise
                        </span>
                    )}
                    <p className="mt-1 line-clamp-2 text-sm text-slate-500 dark:text-slate-400">{description || '—'}</p>
                </div>
            </div>
            {canOpen ? (
                <span className={openCtaClassName}>{isAnalytic ? 'Ir para tela' : 'Abrir'}</span>
            ) : null}
        </>
    );

    if (canOpen && href) {
        return (
            <Link href={href} className={cardShellClassName}>
                {body}
            </Link>
        );
    }

    if (canOpen && !href) {
        return (
            <button type="button" onClick={onOpen} className={`${cardShellClassName} w-full`}>
                {body}
            </button>
        );
    }

    return (
        <article className={cardShellClassName}>
            {body}
        </article>
    );
}
