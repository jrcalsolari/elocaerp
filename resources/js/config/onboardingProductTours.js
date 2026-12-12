/** Tours de primeira visita após onboarding (ordem do assistente de promo). */
export const ONBOARDING_PRODUCT_TOURS = [
    {
        route: 'construtor.index',
        storageKey: 'gestaohub.first-run-construtor',
    },
    {
        route: 'automation.agents.index',
        storageKey: 'gestaohub.first-run-automation-agents',
    },
    {
        route: 'platform.activation.index',
        storageKey: 'gestaohub.first-run-activation',
    },
];

export function productTourStorageKey(routeName) {
    return ONBOARDING_PRODUCT_TOURS.find((entry) => entry.route === routeName)?.storageKey ?? null;
}

export function markProductTourSeen(routeName) {
    const key = productTourStorageKey(routeName);

    if (key && typeof window !== 'undefined') {
        window.localStorage.setItem(key, '1');
    }
}

export function hasSeenProductTour(routeName) {
    const key = productTourStorageKey(routeName);

    if (!key || typeof window === 'undefined') {
        return true;
    }

    return Boolean(window.localStorage.getItem(key));
}