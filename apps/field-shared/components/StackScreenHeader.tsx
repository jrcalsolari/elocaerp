import type { ReactNode } from 'react';
import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { PressableScale } from './PressableScale';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { GlassChrome } from './GlassSurface';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';

type Props = {
  title: string;
  subtitle?: string;
  onBack: () => void;
  backLabel?: string;
  trailing?: ReactNode;
  accentColor?: string;
};

export function StackScreenHeader({ title, subtitle, onBack, backLabel = 'Voltar', trailing, accentColor = colors.primary }: Props) {
  const insets = useSafeAreaInsets();

  return (
    <View style={{ paddingTop: insets.top, paddingHorizontal: spacing.md, paddingBottom: spacing.xs, backgroundColor: colors.canvas }}>
      <GlassChrome
        style={{
          borderRadius: radius.lg,
          padding: spacing.sm,
          paddingHorizontal: spacing.md,
          ...shadow.card,
        }}
      >
        <View style={{ height: 3, width: 40, borderRadius: 2, backgroundColor: accentColor, marginBottom: spacing.xs }} />
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <PressableScale
          onPress={onBack}
          scaleTo={0.96}
          style={{
            flexDirection: 'row',
            alignItems: 'center',
            gap: spacing.xs,
            minHeight: 44,
            paddingRight: spacing.sm,
          }}
        >
          <View
            style={{
              width: 36,
              height: 36,
              borderRadius: 18,
              backgroundColor: colors.surface,
              alignItems: 'center',
              justifyContent: 'center',
              ...shadow.card,
            }}
          >
            <FontAwesome6 name="arrow-left" size={16} color={colors.ink} />
          </View>
          <Text style={{ ...typography.caption, color: colors.textSecondary }}>{backLabel}</Text>
        </PressableScale>
        {trailing}
      </View>
      <Text style={{ ...typography.titleLarge, fontSize: 20, marginTop: spacing.xs }}>{title}</Text>
      {subtitle ? (
        <Text style={{ ...typography.body, color: colors.textSecondary, marginTop: spacing.xs }}>{subtitle}</Text>
      ) : null}
      </GlassChrome>
    </View>
  );
}
