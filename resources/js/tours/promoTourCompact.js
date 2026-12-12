import { isPromoFlowPrimedForRoute } from '@/config/onboardingMandatoryPromo';

/**
 * Onboarding promo: fluxograma e foto já apareceram no wizard — tour foca na tela real.
 */
export function isCompactPromoTour(routeName) {
    return isPromoFlowPrimedForRoute(routeName);
}