export const HIDE_WIZARD_FOR_TOUR_KEY = 'gestaohub.onboarding-promo-tour-open';

export const PROMO_ACTIVE_ROUTE_KEY = 'gestaohub.onboarding-promo-active-route';

/** Rota cujo fluxograma já foi exibido no wizard — tour pula foto/diagrama repetidos. */
export const PROMO_FLOW_PRIMED_ROUTE_KEY = 'gestaohub.onboarding-promo-flow-primed-route';

export function isMandatoryPromoTourSession() {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.sessionStorage.getItem(HIDE_WIZARD_FOR_TOUR_KEY) === '1';
}

export function setMandatoryPromoTourSession(routeName) {
    if (typeof window === 'undefined') {
        return;
    }

    window.sessionStorage.setItem(HIDE_WIZARD_FOR_TOUR_KEY, '1');

    if (routeName) {
        window.sessionStorage.setItem(PROMO_ACTIVE_ROUTE_KEY, routeName);
    }
}

export function clearMandatoryPromoTourSession() {
    if (typeof window === 'undefined') {
        return;
    }

    window.sessionStorage.removeItem(HIDE_WIZARD_FOR_TOUR_KEY);
    window.sessionStorage.removeItem(PROMO_ACTIVE_ROUTE_KEY);
    window.sessionStorage.removeItem(PROMO_FLOW_PRIMED_ROUTE_KEY);
}

export function markPromoFlowPrimed(routeName) {
    if (typeof window === 'undefined' || !routeName) {
        return;
    }

    window.sessionStorage.setItem(PROMO_FLOW_PRIMED_ROUTE_KEY, routeName);
}

export function isPromoFlowPrimedForRoute(routeName) {
    if (typeof window === 'undefined' || !routeName) {
        return false;
    }

    return window.sessionStorage.getItem(PROMO_FLOW_PRIMED_ROUTE_KEY) === routeName;
}

export function mandatoryPromoActiveRoute() {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.sessionStorage.getItem(PROMO_ACTIVE_ROUTE_KEY);
}