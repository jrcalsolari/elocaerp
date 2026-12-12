import { Link } from '@inertiajs/react';

function decodePaginationLabel(label) {
    return String(label ?? '')
        .replace(/&laquo;/gi, '')
        .replace(/&raquo;/gi, '')
        .replace(/&nbsp;/gi, ' ')
        .replace(/<[^>]*>/g, '')
        .trim();
}

function paginationKind(label) {
    const text = decodePaginationLabel(label);

    if (!text || text === '...') {
        return 'ellipsis';
    }

    if (/^anterior$/i.test(text) || /previous/i.test(text)) {
        return 'prev';
    }

    if (/^pr[oó]ximo$/i.test(text) || /next/i.test(text)) {
        return 'next';
    }

    return 'page';
}

function pageFromLinkUrl(url, pageQueryKey = 'page') {
    if (!url) {
        return null;
    }

    try {
        const parsed = new URL(url, window.location.origin);

        return parsed.searchParams.get(pageQueryKey) ?? parsed.searchParams.get('page') ?? '1';
    } catch {
        return '1';
    }
}

function pageButtonClass(active = false) {
    if (active) {
        return 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-indigo-600 px-3 text-sm font-semibold text-white shadow-sm shadow-indigo-500/25';
    }

    return (
        'inline-flex h-9 min-w-9 items-center justify-center rounded-lg border border-gray-200 bg-white px-3 text-sm font-medium text-gray-700 ' +
        'transition hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-700 ' +
        'dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:border-indigo-500 dark:hover:bg-indigo-950/40 dark:hover:text-indigo-200'
    );
}

function PageControl({ link, onPageChange, pageQueryKey }) {
    const kind = paginationKind(link.label);
    const text = decodePaginationLabel(link.label);
    const className = `${pageButtonClass(link.active)} ${kind !== 'page' ? 'gap-1.5' : ''}`;
    const content =
        kind === 'prev' ? (
            <>
                <i className="fa-solid fa-chevron-left text-[10px]" aria-hidden />
                <span>{text || 'Anterior'}</span>
            </>
        ) : kind === 'next' ? (
            <>
                <span>{text || 'Próximo'}</span>
                <i className="fa-solid fa-chevron-right text-[10px]" aria-hidden />
            </>
        ) : (
            text
        );

    if (typeof onPageChange === 'function') {
        const page = pageFromLinkUrl(link.url, pageQueryKey);

        return (
            <button
                type="button"
                onClick={() => onPageChange(Number(page))}
                className={className}
                aria-current={link.active ? 'page' : undefined}
            >
                {content}
            </button>
        );
    }

    return (
        <Link
            href={link.url}
            preserveScroll
            preserveState
            preserveUrl
            className={className}
            aria-current={link.active ? 'page' : undefined}
        >
            {content}
        </Link>
    );
}

export default function PaginationNav({ links = [], onPageChange, pageQueryKey = 'page' }) {
    if (!links.length) {
        return null;
    }

    return (
        <nav
            className="inline-flex flex-wrap items-center gap-1 rounded-xl border border-gray-200 bg-gray-50/90 p-1 dark:border-gray-700 dark:bg-gray-800/80"
            aria-label="Paginação"
        >
            {links.map((link, index) => {
                const kind = paginationKind(link.label);
                const text = decodePaginationLabel(link.label);

                if (kind === 'ellipsis' || text === '...') {
                    return (
                        <span
                            key={index}
                            className="inline-flex h-9 min-w-6 items-center justify-center px-1 text-sm tracking-widest text-gray-400"
                        >
                            …
                        </span>
                    );
                }

                if (!link.url) {
                    return (
                        <span
                            key={index}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-gray-100 px-3 text-sm text-gray-300 dark:border-gray-800 dark:text-gray-600"
                        >
                            {kind === 'prev' && <i className="fa-solid fa-chevron-left text-[10px]" aria-hidden />}
                            <span>{kind === 'page' ? text : text || (kind === 'prev' ? 'Anterior' : 'Próximo')}</span>
                            {kind === 'next' && <i className="fa-solid fa-chevron-right text-[10px]" aria-hidden />}
                        </span>
                    );
                }

                return (
                    <PageControl
                        key={index}
                        link={link}
                        onPageChange={onPageChange}
                        pageQueryKey={pageQueryKey}
                    />
                );
            })}
        </nav>
    );
}
