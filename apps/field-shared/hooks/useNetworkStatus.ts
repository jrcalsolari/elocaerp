import { useEffect, useState } from 'react';

/**
 * `true` = conectado, `false` = sem rede, `null` = NetInfo indisponível (web/tests).
 */
export function useNetworkStatus(): boolean | null {
  const [online, setOnline] = useState<boolean | null>(null);

  useEffect(() => {
    let unsubscribe: (() => void) | undefined;

    void import('@react-native-community/netinfo')
      .then((NetInfo) => {
        const api = NetInfo.default;
        void api.fetch().then((state) => {
          setOnline(state.isConnected ?? false);
        });
        unsubscribe = api.addEventListener((state) => {
          setOnline(state.isConnected ?? false);
        });
      })
      .catch(() => {
        setOnline(null);
      });

    return () => {
      unsubscribe?.();
    };
  }, []);

  return online;
}
