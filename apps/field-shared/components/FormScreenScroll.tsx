import type { ReactNode } from 'react';
import { Platform, ScrollView, View, useWindowDimensions, type ScrollViewProps } from 'react-native';
import { spacing } from '../theme/tokens';

const WEB_FORM_MAX_WIDTH = 520;

type Props = {
  children: ReactNode;
} & Pick<ScrollViewProps, 'keyboardShouldPersistTaps'>;

/** Padding e largura máxima de formulários (mobile cheio; web centralizado). */
export function FormScreenScroll({ children, keyboardShouldPersistTaps = 'handled' }: Props) {
  const { width } = useWindowDimensions();
  const isWeb = Platform.OS === 'web';
  const maxWidth = isWeb ? Math.min(WEB_FORM_MAX_WIDTH, width - spacing.md * 2) : undefined;

  return (
    <ScrollView
      keyboardShouldPersistTaps={keyboardShouldPersistTaps}
      contentContainerStyle={{
        paddingHorizontal: spacing.md,
        paddingTop: spacing.md,
        paddingBottom: spacing.xxl,
        ...(isWeb ? { alignItems: 'center' as const } : {}),
      }}
    >
      <View style={{ width: '100%', maxWidth, gap: spacing.xs }}>{children}</View>
    </ScrollView>
  );
}
