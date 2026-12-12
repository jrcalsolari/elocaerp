import { FontAwesome6 } from '@expo/vector-icons';
import type { ReactNode } from 'react';
import { Text, View } from 'react-native';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { GlassChrome } from './GlassSurface';
import { StatusChip } from './StatusChip';

export type RecordDetailMetric = {
  label: string;
  value: string;
  emphasize?: boolean;
};

type Props = {
  accentColor?: string;
  icon?: keyof typeof FontAwesome6.glyphMap;
  eyebrow?: string;
  title: string;
  subtitle?: string;
  statusLabel?: string;
  statusTone?: string;
  metrics?: RecordDetailMetric[];
  footer?: ReactNode;
};

export function RecordDetailHero({
  accentColor = colors.primary,
  icon = 'file-lines',
  eyebrow,
  title,
  subtitle,
  statusLabel,
  statusTone,
  metrics,
  footer,
}: Props) {
  const visibleMetrics = (metrics ?? []).filter((m) => m.value && m.value !== '—').slice(0, 3);

  return (
    <GlassChrome
      style={{
        borderRadius: radius.xl,
        marginBottom: spacing.md,
        overflow: 'hidden',
        ...shadow.card,
      }}
    >
      <View style={{ height: 4, backgroundColor: accentColor }} />
      <View style={{ padding: spacing.md }}>
        <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: spacing.md }}>
          <View
            style={{
              width: 52,
              height: 52,
              borderRadius: radius.md,
              backgroundColor: colors.accentSoft,
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <FontAwesome6 name={icon} size={22} color={accentColor} />
          </View>
          <View style={{ flex: 1, minWidth: 0 }}>
            {eyebrow ? (
              <Text style={{ ...typography.caption, color: colors.textMuted, letterSpacing: 0.4, textTransform: 'uppercase' }}>
                {eyebrow}
              </Text>
            ) : null}
            <Text style={{ ...typography.title, marginTop: eyebrow ? 2 : 0 }} numberOfLines={3}>
              {title}
            </Text>
            {subtitle ? (
              <Text style={{ ...typography.body, color: colors.textSecondary, marginTop: 4 }} numberOfLines={2}>
                {subtitle}
              </Text>
            ) : null}
            {statusLabel ? (
              <View style={{ marginTop: spacing.sm, alignSelf: 'flex-start' }}>
                <StatusChip label={statusLabel} tone={statusTone} />
              </View>
            ) : null}
          </View>
        </View>

        {visibleMetrics.length > 0 ? (
          <View
            style={{
              flexDirection: 'row',
              marginTop: spacing.md,
              paddingTop: spacing.md,
              borderTopWidth: 1,
              borderTopColor: colors.borderSubtle,
              gap: spacing.sm,
            }}
          >
            {visibleMetrics.map((metric, index) => (
              <View
                key={metric.label}
                style={{
                  flex: 1,
                  paddingRight: index < visibleMetrics.length - 1 ? spacing.sm : 0,
                  borderRightWidth: index < visibleMetrics.length - 1 ? 1 : 0,
                  borderRightColor: colors.borderSubtle,
                }}
              >
                <Text style={{ ...typography.caption, color: colors.textMuted }}>{metric.label}</Text>
                <Text
                  style={{
                    ...(metric.emphasize ? typography.title : typography.subtitle),
                    color: metric.emphasize ? accentColor : colors.text,
                    marginTop: 4,
                  }}
                  numberOfLines={1}
                >
                  {metric.value}
                </Text>
              </View>
            ))}
          </View>
        ) : null}

        {footer ? <View style={{ marginTop: spacing.md }}>{footer}</View> : null}
      </View>
    </GlassChrome>
  );
}
