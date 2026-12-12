import type { ReactNode } from 'react';
import { useEffect } from 'react';
import { Platform } from 'react-native';
import { GestureHandlerRootView } from 'react-native-gesture-handler';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import * as SplashScreen from 'expo-splash-screen';
import { FieldSystemChrome } from './components/FieldSystemChrome';
import { ToastProvider } from './components/Toast';
import { FieldFontGate } from './hooks/useFieldFonts';
import { colors } from './theme/tokens';

if (Platform.OS !== 'web') {
  SplashScreen.preventAutoHideAsync().catch(() => undefined);
}

type Props = {
  children: ReactNode;
};

/** Ordem: gesture → safe area → fontes → toast (toast usa `useSafeAreaInsets`). */
export function FieldAppRoot({ children }: Props) {
  useEffect(() => {
    if (Platform.OS === 'web') {
      return;
    }
    // Android 12+ mantém o overlay nativo até hideAsync — não esperar RootNavigator/fontes.
    SplashScreen.hideAsync().catch(() => undefined);
  }, []);

  return (
    <GestureHandlerRootView style={{ flex: 1, backgroundColor: colors.canvas }}>
      <SafeAreaProvider style={{ flex: 1, backgroundColor: colors.canvas }}>
        <FieldSystemChrome />
        <FieldFontGate>
          <ToastProvider>{children}</ToastProvider>
        </FieldFontGate>
      </SafeAreaProvider>
    </GestureHandlerRootView>
  );
}
