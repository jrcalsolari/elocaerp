import { Pressable, Text, View } from 'react-native';
import { formatNotificationWhen } from '../fieldNotifications';
import { colors, radius, spacing, typography } from '../theme/tokens';
import { GlassChrome } from './GlassSurface';

type Props = {
  title: string;
  body?: string | null;
  createdAt?: string | null;
  unread?: boolean;
  accentColor?: string;
  onPress: () => void;
};

export function NotificationRow({ title, body, createdAt, unread, accentColor = colors.ink, onPress }: Props) {
  return (
    <Pressable onPress={onPress} accessibilityRole="button">
      <GlassChrome
        style={{
          borderRadius: radius.lg,
          padding: spacing.md,
          marginBottom: spacing.sm,
          borderLeftWidth: unread ? 3 : 0,
          borderLeftColor: unread ? accentColor : 'transparent',
        }}
      >
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm }}>
          <Text style={{ ...typography.subtitle, flex: 1 }} numberOfLines={2}>
            {title}
          </Text>
          {unread ? (
            <View
              style={{
                width: 8,
                height: 8,
                borderRadius: 4,
                backgroundColor: accentColor,
                marginTop: 6,
              }}
            />
          ) : null}
        </View>
        {body ? (
          <Text style={{ ...typography.body, marginTop: spacing.xs, color: colors.textSecondary }} numberOfLines={3}>
            {body}
          </Text>
        ) : null}
        {createdAt ? (
          <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.textMuted }}>
            {formatNotificationWhen(createdAt)}
          </Text>
        ) : null}
      </GlassChrome>
    </Pressable>
  );
}
