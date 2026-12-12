import { Pressable, Text, View } from 'react-native';
import { type AgendaTab, agendaTabLabels } from '../agenda';
import { colors, spacing, typography } from '../theme/tokens';

type Props = {
  tab: AgendaTab;
  onChange: (tab: AgendaTab) => void;
  accent?: string;
};

export function AgendaTabBar({ tab, onChange, accent = colors.primary }: Props) {
  return (
    <View style={{ flexDirection: 'row', marginTop: spacing.md, gap: spacing.xs }}>
      {(Object.keys(agendaTabLabels) as AgendaTab[]).map((key) => {
        const active = tab === key;
        return (
          <Pressable
            key={key}
            onPress={() => onChange(key)}
            style={{
              flex: 1,
              minHeight: 44,
              borderRadius: 999,
              backgroundColor: active ? accent : colors.surface,
              borderWidth: 1,
              borderColor: active ? accent : colors.border,
              alignItems: 'center',
              justifyContent: 'center',
              paddingHorizontal: 8,
            }}
          >
            <Text
              style={{
                ...typography.caption,
                fontWeight: '600',
                color: active ? '#fff' : colors.textSecondary,
              }}
              numberOfLines={1}
            >
              {agendaTabLabels[key]}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}
