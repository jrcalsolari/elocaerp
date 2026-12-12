import * as Haptics from 'expo-haptics';
import { Platform } from 'react-native';
import { useCallback } from 'react';

const native = Platform.OS !== 'web';

export function useFieldHaptics() {
  const selection = useCallback(async () => {
    if (!native) {
      return;
    }
    await Haptics.selectionAsync();
  }, []);

  const lightImpact = useCallback(async () => {
    if (!native) {
      return;
    }
    await Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
  }, []);

  const success = useCallback(async () => {
    if (!native) {
      return;
    }
    await Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
  }, []);

  return { selection, lightImpact, success };
}
