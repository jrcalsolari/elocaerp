import { FontAwesome6 } from '@expo/vector-icons';
import * as Haptics from 'expo-haptics';
import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from 'react';
import { Text, View } from 'react-native';
import Animated, { FadeInDown, FadeOutUp } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { GlassChrome } from './GlassSurface';

type ToastKind = 'info' | 'success' | 'error';

type ToastItem = { id: number; message: string; kind: ToastKind };

type ToastContextValue = {
  show: (message: string, kind?: ToastKind) => void;
};

const ToastContext = createContext<ToastContextValue | null>(null);

let toastId = 0;

const kindMeta: Record<ToastKind, { icon: keyof typeof FontAwesome6.glyphMap; accent: string }> = {
  info: { icon: 'circle-info', accent: colors.ink },
  success: { icon: 'circle-check', accent: colors.success },
  error: { icon: 'triangle-exclamation', accent: colors.danger },
};

function pulseHaptic(kind: ToastKind) {
  if (kind === 'success') {
    void Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
    return;
  }
  if (kind === 'error') {
    void Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
    return;
  }
  void Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
}

export function ToastProvider({ children }: { children: ReactNode }) {
  const [current, setCurrent] = useState<ToastItem | null>(null);
  const insets = useSafeAreaInsets();

  const show = useCallback((message: string, kind: ToastKind = 'info') => {
    const id = ++toastId;
    pulseHaptic(kind);
    setCurrent({ id, message, kind });
    setTimeout(() => {
      setCurrent((prev) => (prev?.id === id ? null : prev));
    }, 3500);
  }, []);

  const value = useMemo(() => ({ show }), [show]);

  const meta = current ? kindMeta[current.kind] : kindMeta.info;

  return (
    <ToastContext.Provider value={value}>
      {children}
      {current ? (
        <Animated.View
          key={current.id}
          entering={FadeInDown.springify().damping(18).stiffness(220)}
          exiting={FadeOutUp.duration(200)}
          pointerEvents="none"
          style={{
            position: 'absolute',
            left: spacing.md,
            right: spacing.md,
            top: insets.top + spacing.sm,
            zIndex: 9999,
          }}
        >
          <GlassChrome
            style={{
              borderRadius: radius.lg,
              paddingVertical: spacing.sm,
              paddingHorizontal: spacing.md,
              borderLeftWidth: 4,
              borderLeftColor: meta.accent,
              ...shadow.toast,
            }}
          >
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
              <FontAwesome6 name={meta.icon} size={18} color={meta.accent} />
              <Text style={{ ...typography.body, color: colors.ink, flex: 1 }}>{current.message}</Text>
            </View>
          </GlassChrome>
        </Animated.View>
      ) : null}
    </ToastContext.Provider>
  );
}

export function useToast(): ToastContextValue {
  const ctx = useContext(ToastContext);
  if (!ctx) {
    throw new Error('useToast must be used within ToastProvider');
  }
  return ctx;
}
