import { Platform, Pressable, type PressableProps, type ViewStyle } from 'react-native';
import Animated, { useAnimatedStyle, useSharedValue, withSpring } from 'react-native-reanimated';

const AnimatedPressable = Animated.createAnimatedComponent(Pressable);

type Props = PressableProps & {
  style?: ViewStyle | ViewStyle[];
  scaleTo?: number;
};

function PressableScaleNative({ children, style, scaleTo = 0.98, disabled, ...rest }: Props) {
  const scale = useSharedValue(1);
  const animatedStyle = useAnimatedStyle(() => ({
    transform: [{ scale: scale.value }],
  }));

  return (
    <AnimatedPressable
      {...rest}
      disabled={disabled}
      onPressIn={() => {
        if (!disabled) {
          scale.value = withSpring(scaleTo, { damping: 20, stiffness: 400 });
        }
      }}
      onPressOut={() => {
        scale.value = withSpring(1, { damping: 20, stiffness: 400 });
      }}
      style={[style, animatedStyle]}
    >
      {children}
    </AnimatedPressable>
  );
}

export function PressableScale({ children, style, scaleTo = 0.98, disabled, ...rest }: Props) {
  if (Platform.OS === 'web') {
    return (
      <Pressable {...rest} disabled={disabled} style={({ pressed }) => [style, pressed ? { opacity: 0.92 } : null]}>
        {children}
      </Pressable>
    );
  }

  return (
    <PressableScaleNative style={style} scaleTo={scaleTo} disabled={disabled} {...rest}>
      {children}
    </PressableScaleNative>
  );
}
