import { Text, View } from 'react-native';
import { type AgendaTab } from '../agenda';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, radius, spacing, typography } from '../theme/tokens';
import { PressableScale } from './PressableScale';

export type DispatchDaySummary = {
  scheduled: number;
  impeded: number;
  completed: number;
  total: number;
};

type Props = {
  summary: DispatchDaySummary;
  tab: AgendaTab;
  onSelectTab: (tab: AgendaTab) => void;
  accent?: string;
};

/** Filtros compactos — progresso principal fica no DayHero. */
export function DispatchSummaryBar({ summary, tab, onSelectTab, accent = colors.primary }: Props) {
  const haptics = useFieldHaptics();

  const selectTab = (next: AgendaTab) => {
    if (next === tab) {
      return;
    }
    void haptics.selection();
    onSelectTab(next);
  };

  const chips: { key: AgendaTab; label: string; count: number }[] = [
    { key: 'scheduled', label: 'Em aberto', count: summary.scheduled },
    { key: 'impeded', label: summary.impeded === 1 ? 'Impedida' : 'Impedidas', count: summary.impeded },
    { key: 'completed', label: summary.completed === 1 ? 'Concluída' : 'Concluídas', count: summary.completed },
  ];

  return (
    <View style={{ flexDirection: 'row', marginTop: spacing.sm, marginBottom: spacing.sm, gap: spacing.xs }}>
      {chips.map((chip) => {
        const active = tab === chip.key;
        return (
          <PressableScale
            key={chip.key}
            onPress={() => selectTab(chip.key)}
            scaleTo={0.97}
            style={{
              flex: 1,
              paddingVertical: spacing.sm,
              paddingHorizontal: spacing.xs,
              borderRadius: radius.pill,
              backgroundColor: active ? colors.ink : colors.surfaceMuted,
              alignItems: 'center',
            }}
          >
            <Text style={{ ...typography.subtitle, fontSize: 16, color: active ? '#fff' : colors.text }}>{chip.count}</Text>
            <Text
              style={{
                ...typography.caption,
                fontSize: 11,
                marginTop: 2,
                color: active ? 'rgba(255,255,255,0.85)' : colors.textSecondary,
              }}
              numberOfLines={1}
            >
              {chip.label}
            </Text>
          </PressableScale>
        );
      })}
    </View>
  );
}
