import { FontAwesome6 } from '@expo/vector-icons';
import { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import Animated, { FadeIn, FadeOut, ZoomIn } from 'react-native-reanimated';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { GlassChrome } from './GlassSurface';

type Props = {
  visible: boolean;
  title?: string;
  subtitle?: string;
  accentColor?: string;
};

export function SuccessMomentOverlay({
  visible,
  title = 'Visita concluída',
  subtitle = 'Bom trabalho — dados sincronizados.',
  accentColor = colors.success,
}: Props) {
  const haptics = useFieldHaptics();

  useEffect(() => {
    if (visible) {
      void haptics.success();
    }
  }, [visible, haptics]);

  if (!visible) {
    return null;
  }

  return (
    <Animated.View
      entering={FadeIn.duration(220)}
      exiting={FadeOut.duration(280)}
      pointerEvents="none"
      style={{
        position: 'absolute',
        top: 0,
        left: 0,
        right: 0,
        bottom: 0,
        backgroundColor: colors.overlay,
        alignItems: 'center',
        justifyContent: 'center',
        zIndex: 100,
        padding: spacing.lg,
      }}
    >
      <Animated.View entering={ZoomIn.springify().damping(14).stiffness(180)} style={{ maxWidth: 320, width: '100%' }}>
        <GlassChrome
          style={{
            borderRadius: radius.xl,
            padding: spacing.lg,
            alignItems: 'center',
            ...shadow.elevated,
          }}
        >
          <View style={{ height: 4, width: 56, borderRadius: 2, backgroundColor: accentColor, marginBottom: spacing.md }} />
          <View
            style={{
              width: 64,
              height: 64,
              borderRadius: 32,
              backgroundColor: accentColor,
              alignItems: 'center',
              justifyContent: 'center',
              marginBottom: spacing.md,
            }}
          >
            <FontAwesome6 name="check" size={28} color="#fff" />
          </View>
          <Text style={{ ...typography.titleLarge, textAlign: 'center' }}>{title}</Text>
          <Text style={{ ...typography.body, color: colors.textSecondary, textAlign: 'center', marginTop: spacing.sm }}>
            {subtitle}
          </Text>
        </GlassChrome>
      </Animated.View>
    </Animated.View>
  );
}

/** Auto-hide após `durationMs`. */
export function useSuccessMoment(durationMs = 2000) {
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    if (!visible) {
      return;
    }
    const timer = setTimeout(() => setVisible(false), durationMs);
    return () => clearTimeout(timer);
  }, [visible, durationMs]);

  const trigger = () => setVisible(true);

  return { visible, trigger, dismiss: () => setVisible(false) };
}
