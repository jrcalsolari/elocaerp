import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const MODAL_ONLY_KEYS = new Set(['modalProps']);

function urlWithoutHash(url) {
    const parsed = new URL(url.href, window.location.origin);
    parsed.hash = '';

    return parsed;
}

function isSameUrlWithoutHash(url1, url2) {
    return urlWithoutHash(url1).href === urlWithoutHash(url2).href;
}

function visitTouchesListKeys(visit, listKeys) {
    const only = visit.only ?? [];

    if (only.length === 0) {
        return false;
    }

    if (only.length === 1 && MODAL_ONLY_KEYS.has(only[0])) {
        return false;
    }

    const keySet = new Set(listKeys);

    return only.some((key) => keySet.has(key));
}

/**
 * Detecta partial reloads Inertia que afetam props da listagem (sort, filtro, paginação).
 */
export function useListLoading(onlyKeys) {
    const keys = useMemo(
        () => (Array.isArray(onlyKeys) ? onlyKeys : [onlyKeys]).filter(Boolean),
        [onlyKeys],
    );
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (keys.length === 0) {
            return undefined;
        }

        const onStart = (event) => {
            const visit = event.detail.visit;

            if (
                isSameUrlWithoutHash(visit.url, window.location) &&
                visitTouchesListKeys(visit, keys)
            ) {
                setLoading(true);
            }
        };

        const onFinish = () => {
            setLoading(false);
        };

        const removeStart = router.on('start', onStart);
        const removeFinish = router.on('finish', onFinish);
        const removeCancel = router.on('cancel', onFinish);

        return () => {
            removeStart();
            removeFinish();
            removeCancel();
        };
    }, [keys]);

    return { loading };
}
