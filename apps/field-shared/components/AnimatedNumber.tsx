import { useEffect, useState } from 'react';
import { Text, type TextStyle } from 'react-native';
import { runOnJS, useAnimatedReaction, useSharedValue, withTiming } from 'react-native-reanimated';

type Props = {
  value: number;
  durationMs?: number;
  style?: TextStyle;
};

export function AnimatedNumber({ value, durationMs = 650, style }: Props) {
  const animated = useSharedValue(value);
  const [display, setDisplay] = useState(value);

  useEffect(() => {
    animated.value = withTiming(value, { duration: durationMs });
  }, [animated, durationMs, value]);

  useAnimatedReaction(
    () => Math.round(animated.value),
    (current, previous) => {
      if (current !== previous) {
        runOnJS(setDisplay)(current);
      }
    },
    [animated],
  );

  return <Text style={style}>{display}</Text>;
}
