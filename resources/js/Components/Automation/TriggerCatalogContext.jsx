import { EVENT_GROUPS } from '@/config/automationSchedule';
import { createContext, useContext, useMemo } from 'react';

const FallbackLabels = Object.fromEntries(
    EVENT_GROUPS.flatMap((g) => g.events.map((e) => [e.value, e.label])),
);

const TriggerCatalogContext = createContext({
    eventGroups: EVENT_GROUPS,
    eventLabels: FallbackLabels,
});

export function TriggerCatalogProvider({ children, eventGroups, eventLabels }) {
    const value = useMemo(
        () => ({
            eventGroups: eventGroups?.length ? eventGroups : EVENT_GROUPS,
            eventLabels: { ...FallbackLabels, ...(eventLabels ?? {}) },
        }),
        [eventGroups, eventLabels],
    );

    return <TriggerCatalogContext.Provider value={value}>{children}</TriggerCatalogContext.Provider>;
}

export function useTriggerCatalog() {
    return useContext(TriggerCatalogContext);
}

export function useEventLabel(key) {
    const { eventLabels } = useTriggerCatalog();

    return eventLabels[key] ?? key;
}