/** Termo de busca da listagem atual (props Inertia ou query string). */
export function currentListSearch(pageProps) {
    const fromFilters = pageProps?.filters?.search;

    if (fromFilters) {
        return fromFilters;
    }

    if (typeof window === 'undefined') {
        return null;
    }

    return new URLSearchParams(window.location.search).get('search');
}
