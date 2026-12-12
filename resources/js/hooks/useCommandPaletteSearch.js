import {
    buildCommandPaletteScreens,
    filterCommandPaletteScreens,
    mapPartnerLookupResult,
    mapProductLookupResult,
} from '@/config/commandPalette';
import { lookupSearch } from '@/filters/lookupSearch';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const SEARCH_DEBOUNCE_MS = 250;

const GROUP_LABELS = {
    screens: 'Telas',
    partners: 'Parceiros',
    products: 'Produtos',
};

export function useCommandPaletteSearch(open) {
    const pageProps = usePage().props;
    const isMaster = Boolean(pageProps.auth?.user?.is_master);
    const permissions = pageProps.auth?.permissions;
    const sidebarViewPermissions = pageProps.sidebarViewPermissions;
    const companyModules = pageProps.companyModules;
    const screens = useMemo(
        () => buildCommandPaletteScreens(isMaster, permissions ?? [], sidebarViewPermissions ?? {}, companyModules ?? null),
        [isMaster, permissions, sidebarViewPermissions, companyModules],
    );
    const [query, setQuery] = useState('');
    const [loading, setLoading] = useState(false);
    const [partnerResults, setPartnerResults] = useState([]);
    const [productResults, setProductResults] = useState([]);
    const requestIdRef = useRef(0);

    const reset = useCallback(() => {
        setQuery('');
        setLoading(false);
        setPartnerResults([]);
        setProductResults([]);
        requestIdRef.current += 1;
    }, []);

    useEffect(() => {
        if (!open) {
            reset();
        }
    }, [open, reset]);

    useEffect(() => {
        const trimmed = query.trim();

        if (!trimmed) {
            setLoading(false);
            setPartnerResults([]);
            setProductResults([]);
            return undefined;
        }

        const requestId = requestIdRef.current + 1;
        requestIdRef.current = requestId;
        setLoading(true);

        const timer = window.setTimeout(async () => {
            try {
                const [partners, products] = await Promise.all([
                    lookupSearch('partners', trimmed),
                    lookupSearch('products', trimmed),
                ]);

                if (requestIdRef.current !== requestId) {
                    return;
                }

                setPartnerResults(partners.map(mapPartnerLookupResult));
                setProductResults(products.map(mapProductLookupResult));
            } catch {
                if (requestIdRef.current !== requestId) {
                    return;
                }

                setPartnerResults([]);
                setProductResults([]);
            } finally {
                if (requestIdRef.current === requestId) {
                    setLoading(false);
                }
            }
        }, SEARCH_DEBOUNCE_MS);

        return () => window.clearTimeout(timer);
    }, [query]);

    const screenResults = useMemo(
        () => filterCommandPaletteScreens(screens, query),
        [query, screens],
    );

    const groups = useMemo(() => {
        const next = [];

        if (screenResults.length > 0) {
            next.push({ key: 'screens', label: GROUP_LABELS.screens, items: screenResults });
        }

        if (partnerResults.length > 0) {
            next.push({ key: 'partners', label: GROUP_LABELS.partners, items: partnerResults });
        }

        if (productResults.length > 0) {
            next.push({ key: 'products', label: GROUP_LABELS.products, items: productResults });
        }

        return next;
    }, [partnerResults, productResults, screenResults]);

    const flatItems = useMemo(
        () => groups.flatMap((group) => group.items),
        [groups],
    );

    return {
        query,
        setQuery,
        loading,
        groups,
        flatItems,
        hasQuery: query.trim().length > 0,
        isEmpty: !loading && flatItems.length === 0,
    };
}
