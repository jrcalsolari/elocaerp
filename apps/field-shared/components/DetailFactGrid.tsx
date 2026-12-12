import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { colors, spacing, typography } from '../theme/tokens';

export type DetailFact = {
  label: string;
  value: string;
  icon?: keyof typeof FontAwesome6.glyphMap;
};

type Props = {
  facts: DetailFact[];
  columns?: 1 | 2;
};

export function DetailFactGrid({ facts, columns = 2 }: Props) {
  const visible = facts.filter((f) => f.value && f.value !== '—');
  if (visible.length === 0) {
    return null;
  }

  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -spacing.xs }}>
      {visible.map((fact) => (
        <View
          key={fact.label}
          style={{
            width: columns === 2 ? '50%' : '100%',
            paddingHorizontal: spacing.xs,
            paddingVertical: spacing.sm,
          }}
        >
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 4 }}>
            {fact.icon ? <FontAwesome6 name={fact.icon} size={11} color={colors.textMuted} /> : null}
            <Text style={{ ...typography.caption, color: colors.textMuted }}>{fact.label}</Text>
          </View>
          <Text style={{ ...typography.subtitle, fontSize: 15 }}>{fact.value}</Text>
        </View>
      ))}
    </View>
  );
}
