import { markProductTourSeen } from '@/config/onboardingProductTours';
import { isMandatoryPromoTourSession } from '@/config/onboardingMandatoryPromo';
import { tryStartPendingProductTour } from '@/utils/productTourAutostart';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';

/**
 * Inicia tour de produto após navegação (promo obrigatória ou primeira visita).
 */
export function useAutoProductTour({ enabled }) {
    const { props: pageProps } = usePage();
    const lastRouteStartedRef = useRef(null);

    const attemptStart = useCallback(() => {
        if (!enabled || typeof window === 'undefined') {
            return;
        }

        const currentRoute = typeof route === 'function' ? route().current() : null;

        if (!currentRoute) {
            return;
        }

        if (lastRouteStartedRef.current === currentRoute) {
            return;
        }

        if (tryStartPendingProductTour(pageProps)) {
            lastRouteStartedRef.current = currentRoute;

            if (!isMandatoryPromoTourSession()) {
                markProductTourSeen(currentRoute);
            }
        }
    }, [enabled, pageProps]);

    useEffect(() => {
        const timer = window.setTimeout(attemptStart, 350);

        return () => window.clearTimeout(timer);
    }, [attemptStart]);

    useEffect(() => {
        const removeFinish = router.on('finish', () => {
            lastRouteStartedRef.current = null;
            window.setTimeout(attemptStart, 200);
        });

        return () => {
            removeFinish();
        };
    }, [attemptStart]);
}