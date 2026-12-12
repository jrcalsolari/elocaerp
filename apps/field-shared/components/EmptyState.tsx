import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { Button } from './Button';
import { FadeInUp } from './FadeInUp';
import { GlassChrome } from './GlassSurface';

type Props = {
  title: string;
  message: string;
  icon?: keyof typeof FontAwesome6.glyphMap;
  actionLabel?: string;
  onAction?: () => void;
};

export function EmptyState({ title, message, icon = 'calendar-xmark', actionLabel, onAction }: Props) {
  return (
    <FadeInUp delay={40}>
      <View style={{ padding: spacing.lg, alignItems: 'center' }}>
        <GlassChrome
          style={{
            width: 80,
            height: 80,
            borderRadius: radius.xl,
            alignItems: 'center',
            justifyContent: 'center',
            marginBottom: spacing.md,
            ...shadow.card,
          }}
        >
          <FontAwesome6 name={icon} size={30} color={colors.textMuted} />
        </GlassChrome>
        <Text style={{ ...typography.titleLarge, fontSize: 20, marginBottom: spacing.sm, textAlign: 'center' }}>{title}</Text>
        <Text style={{ ...typography.body, color: colors.textSecondary, textAlign: 'center', marginBottom: spacing.md, maxWidth: 320 }}>
          {message}
        </Text>
        {actionLabel && onAction ? (
          <View style={{ width: '100%', maxWidth: 280 }}>
            <Button label={actionLabel} onPress={onAction} fullWidth />
          </View>
        ) : null}
      </View>
    </FadeInUp>
  );
}
