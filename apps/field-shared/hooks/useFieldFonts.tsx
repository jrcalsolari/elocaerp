import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import {
  Inter_400Regular,
  Inter_500Medium,
  Inter_600SemiBold,
  Inter_700Bold,
  useFonts,
} from '@expo-google-fonts/inter';
import { FieldBootstrapScreen } from '../components/FieldBootstrapScreen';

const FONT_LOAD_TIMEOUT_MS = 10_000;

export function useFieldFonts(): { ready: boolean } {
  const [loaded] = useFonts({
    Inter_400Regular,
    Inter_500Medium,
    Inter_600SemiBold,
    Inter_700Bold,
  });
  const [timedOut, setTimedOut] = useState(false);

  useEffect(() => {
    if (loaded) {
      return;
    }
    const timer = setTimeout(() => setTimedOut(true), FONT_LOAD_TIMEOUT_MS);
    return () => clearTimeout(timer);
  }, [loaded]);

  return { ready: loaded || timedOut };
}

export function FieldFontGate({ children }: { children: ReactNode }) {
  const { ready } = useFieldFonts();
  if (!ready) {
    return <FieldBootstrapScreen message="Carregando interface…" />;
  }
  return <>{children}</>;
}
