import { ONBOARDING_PRODUCT_TOURS, hasSeenProductTour } from '@/config/onboardingProductTours';
import { isMandatoryPromoTourSession } from '@/config/onboardingMandatoryPromo';
import { isTourActive, startTour } from '@/tours/engine';
import { resolveTourSteps } from '@/tours/registry';

export const PENDING_START_PRODUCT_TOUR_KEY = 'gestaohub.pending-start-product-tour';

export function queueProductTourStart(routeName) {
    if (typeof window === 'undefined' || !routeName) {
        return;
    }

    window.sessionStorage.setItem(PENDING_START_PRODUCT_TOUR_KEY, routeName);
}

export function clearQueuedProductTourStart() {
    if (typeof window === 'undefined') {
        return;
    }

    window.sessionStorage.removeItem(PENDING_START_PRODUCT_TOUR_KEY);
}

/**
 * Abre o tour na rota ativa quando há fila de onboarding ou primeira visita.
 */
export function tryStartPendingProductTour(pageProps) {
    if (typeof window === 'undefined' || typeof route !== 'function') {
        return false;
    }

    const currentRoute = route().current();

    if (!currentRoute || currentRoute === 'cockpit.index') {
        return false;
    }

    if (isTourActive()) {
        return false;
    }

    const onboarding = pageProps?.onboarding ?? {};

    if (onboarding.showPendingNotice) {
        return false;
    }

    const mandatoryPromo = isMandatoryPromoTourSession();
    const queuedRoute = window.sessionStorage.getItem(PENDING_START_PRODUCT_TOUR_KEY);
    const flashRoute = pageProps?.flash?.pending_product_tour ?? null;
    const targetRoute = queuedRoute || flashRoute;

    const isProductTourRoute = ONBOARDING_PRODUCT_TOURS.some((entry) => entry.route === currentRoute);

    if (!isProductTourRoute) {
        return false;
    }

    const shouldStartQueued = targetRoute === currentRoute;
    const shouldStartMandatory = mandatoryPromo && shouldStartQueued;
    const shouldStartFirstRun = !mandatoryPromo && !targetRoute && !hasSeenProductTour(currentRoute);

    if (!shouldStartQueued && !shouldStartFirstRun && !shouldStartMandatory) {
        return false;
    }

    if (onboarding.showWizard && !mandatoryPromo) {
        return false;
    }

    const { badge, steps } = resolveTourSteps(pageProps);
    const started = startTour(steps, {
        badge,
        mandatory: mandatoryPromo || onboarding.step === 'promo',
    });

    if (started && shouldStartQueued) {
        clearQueuedProductTourStart();
    }

    return started;
}