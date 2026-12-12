import { useEffect, useRef, useState } from 'react';

/** Incrementa tick quando `refreshing` passa de true → false (pulse no DayHero). */
export function useHeroRefreshPulse(refreshing: boolean) {
  const [pulseKey, setPulseKey] = useState(0);
  const wasRefreshing = useRef(refreshing);

  useEffect(() => {
    if (wasRefreshing.current && !refreshing) {
      setPulseKey((key) => key + 1);
    }
    wasRefreshing.current = refreshing;
  }, [refreshing]);

  return pulseKey;
}
