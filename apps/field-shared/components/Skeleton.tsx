import { useEffect, useRef } from 'react';
import { Animated, View, type ViewStyle } from 'react-native';
import { colors, radius, spacing } from '../theme/tokens';

type Props = {
  height?: number;
  style?: ViewStyle;
};

export function Skeleton({ height = 88, style }: Props) {
  const opacity = useRef(new Animated.Value(0.5)).current;

  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, { toValue: 0.95, duration: 800, useNativeDriver: true }),
        Animated.timing(opacity, { toValue: 0.5, duration: 800, useNativeDriver: true }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [opacity]);

  return (
    <Animated.View
      style={[
        {
          height,
          backgroundColor: colors.surfaceMuted,
          borderRadius: radius.md,
          marginBottom: spacing.sm,
          opacity,
        },
        style,
      ]}
    />
  );
}

/** Skeleton alinhado à timeline `VisitBookingRow`. */
export function VisitListSkeleton({ rows = 4 }: { rows?: number }) {
  return (
    <View>
      {Array.from({ length: rows }, (_, i) => (
        <View key={i} style={{ flexDirection: 'row', marginBottom: spacing.sm, gap: spacing.sm }}>
          <Skeleton height={28} style={{ width: 48, marginBottom: 0 }} />
          <View style={{ flex: 1 }}>
            <Skeleton height={100} style={{ marginBottom: 0, borderRadius: radius.lg }} />
          </View>
        </View>
      ))}
    </View>
  );
}
