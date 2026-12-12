import type { ReactNode } from 'react';
import Animated, { FadeInDown } from 'react-native-reanimated';

type Props = {
  children: ReactNode;
  delay?: number;
  /** Sem animação (ex.: reordenar agenda). */
  disabled?: boolean;
};

export function FadeInUp({ children, delay = 0, disabled = false }: Props) {
  if (disabled) {
    return <>{children}</>;
  }

  return (
    <Animated.View
      style={{ width: '100%', alignSelf: 'stretch' }}
      pointerEvents="box-none"
      entering={FadeInDown.delay(delay).springify().damping(16).stiffness(140)}
    >
      {children}
    </Animated.View>
  );
}
