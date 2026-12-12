import { useEffect } from 'react';
import { Text, View } from 'react-native';
import Animated, { useAnimatedStyle, useSharedValue, withSpring } from 'react-native-reanimated';
import { colors, spacing, typography } from '../theme/tokens';

type Step = {
  label: string;
};

type Props = {
  steps: Step[];
  currentIndex: number;
  accentColor?: string;
};

const SPRING = { damping: 18, stiffness: 220, mass: 0.7 };
const PILL_SIZE = 32;
const TRACK_TOP = (PILL_SIZE - 3) / 2;

function StepPill({
  label,
  stepNumber,
  active,
  done,
  accentColor,
}: {
  label: string;
  stepNumber: number;
  active: boolean;
  done: boolean;
  accentColor: string;
}) {
  const scale = useSharedValue(active ? 1.06 : 1);

  useEffect(() => {
    scale.value = withSpring(active ? 1.06 : 1, SPRING);
  }, [active, scale]);

  const ringStyle = useAnimatedStyle(() => ({
    transform: [{ scale: scale.value }],
  }));

  const filled = active || done;
  const fill = done ? colors.ink : active ? accentColor : colors.surfaceMuted;

  return (
    <View style={{ flex: 1, alignItems: 'center', zIndex: 2 }}>
      <Animated.View
        style={[
          {
            width: PILL_SIZE,
            height: PILL_SIZE,
            borderRadius: PILL_SIZE / 2,
            backgroundColor: fill,
            alignItems: 'center',
            justifyContent: 'center',
            borderWidth: active && !done ? 2 : 0,
            borderColor: `${accentColor}66`,
          },
          ringStyle,
        ]}
      >
        <Text style={{ ...typography.caption, fontWeight: '700', color: filled ? '#fff' : colors.textMuted }}>
          {done ? '✓' : stepNumber}
        </Text>
      </Animated.View>
      <Text
        style={{
          ...typography.caption,
          marginTop: spacing.xs,
          color: active ? colors.ink : colors.textMuted,
          fontWeight: active ? '600' : '400',
          textAlign: 'center',
        }}
        numberOfLines={2}
      >
        {label}
      </Text>
    </View>
  );
}

export function WizardStepPills({ steps, currentIndex, accentColor = colors.primary }: Props) {
  const maxIndex = Math.max(steps.length - 1, 1);
  const targetRatio = currentIndex / maxIndex;
  const fillRatio = useSharedValue(targetRatio);

  useEffect(() => {
    fillRatio.value = withSpring(targetRatio, { ...SPRING, stiffness: 140 });
  }, [targetRatio, fillRatio]);

  const fillStyle = useAnimatedStyle(() => ({
    width: `${fillRatio.value * 100}%`,
  }));

  return (
    <View style={{ marginBottom: spacing.lg, paddingHorizontal: spacing.xs }}>
      <View style={{ position: 'relative', flexDirection: 'row', alignItems: 'flex-start' }}>
        {steps.length > 1 ? (
          <View
            pointerEvents="none"
            style={{
              position: 'absolute',
              left: `${100 / steps.length / 2}%`,
              right: `${100 / steps.length / 2}%`,
              top: TRACK_TOP,
              height: 3,
              borderRadius: 2,
              backgroundColor: colors.borderSubtle,
              overflow: 'hidden',
            }}
          >
            <Animated.View style={[{ height: '100%', backgroundColor: colors.ink, borderRadius: 2 }, fillStyle]} />
          </View>
        ) : null}
        {steps.map((step, index) => (
          <StepPill
            key={step.label}
            label={step.label}
            stepNumber={index + 1}
            active={index === currentIndex}
            done={index < currentIndex}
            accentColor={accentColor}
          />
        ))}
      </View>
    </View>
  );
}
