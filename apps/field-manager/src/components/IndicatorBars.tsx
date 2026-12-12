import { Text, View } from 'react-native';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';

type Props = {
  title: string;
  categories: string[];
  values: number[];
};

export function IndicatorBars({ title, categories, values }: Props) {
  const max = Math.max(1, ...values, 0);
  const rows = categories
    .map((label, index) => ({ label, value: Number(values[index] ?? 0) }))
    .filter((row) => row.label !== '');

  return (
    <GlassListCard>
      <Text style={{ ...typography.subtitle, marginBottom: spacing.sm }}>{title}</Text>
      {rows.length === 0 || rows.every((row) => row.value === 0) ? (
        <Text style={{ ...typography.caption, color: colors.textMuted }}>Sem movimento neste recorte.</Text>
      ) : (
        rows.map((row) => (
          <View key={row.label} style={{ marginBottom: spacing.sm }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm }}>
              <Text style={{ ...typography.caption, color: colors.textSecondary, flex: 1 }} numberOfLines={1}>
                {row.label}
              </Text>
              <Text style={{ ...typography.caption, fontWeight: '700', color: colors.text }}>{row.value}</Text>
            </View>
            <View
              style={{
                marginTop: 4,
                height: 8,
                borderRadius: radius.pill,
                backgroundColor: colors.surfaceMuted,
                overflow: 'hidden',
              }}
            >
              <View
                style={{
                  width: `${Math.max(4, Math.round((row.value / max) * 100))}%`,
                  height: 8,
                  borderRadius: radius.pill,
                  backgroundColor: colors.primary,
                }}
              />
            </View>
          </View>
        ))
      )}
    </GlassListCard>
  );
}
