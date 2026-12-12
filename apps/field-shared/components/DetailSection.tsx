import type { ReactNode } from 'react';
import { View } from 'react-native';
import { SectionHeader } from './SectionHeader';
import { colors, radius, shadow, spacing } from '../theme/tokens';

type Props = {
  title: string;
  children: ReactNode;
  trailing?: ReactNode;
  padded?: boolean;
};

/** Seção de detalhe — superfície sólida (evita “faixa branca” do blur no Android). */
export function DetailSection({ title, children, trailing, padded = true }: Props) {
  return (
    <View style={{ marginBottom: spacing.sm }}>
      <SectionHeader title={title} trailing={trailing} />
      <View
        style={{
          borderRadius: radius.lg,
          padding: padded ? spacing.md : 0,
          overflow: 'hidden',
          backgroundColor: colors.surface,
          borderWidth: 1,
          borderColor: colors.borderSubtle,
          ...shadow.card,
        }}
      >
        {children}
      </View>
    </View>
  );
}
