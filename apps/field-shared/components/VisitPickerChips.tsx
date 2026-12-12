import { FlatList, Pressable, Text } from 'react-native';
import type { VisitListItem } from './VisitCard';
import { colors, radius, spacing, typography } from '../theme/tokens';

type Props = {
  visits: VisitListItem[];
  selectedId?: string;
  onSelect: (id: string) => void;
  max?: number;
};

export function VisitPickerChips({ visits, selectedId, onSelect, max = 12 }: Props) {
  const data = visits.slice(0, max);

  return (
    <FlatList
      horizontal
      data={data}
      keyExtractor={(item) => item.id}
      showsHorizontalScrollIndicator={false}
      style={{ marginTop: spacing.xs }}
      contentContainerStyle={{ paddingRight: spacing.md }}
      nestedScrollEnabled
      renderItem={({ item }) => {
        const active = selectedId === item.id;
        return (
          <Pressable
            onPress={() => onSelect(item.id)}
            style={{
              paddingHorizontal: 14,
              paddingVertical: 10,
              marginRight: spacing.xs,
              borderRadius: radius.pill,
              backgroundColor: active ? colors.ink : colors.surfaceMuted,
            }}
          >
            <Text style={{ ...typography.caption, fontWeight: '600', color: active ? '#fff' : colors.text }}>
              {item.service_order?.number ?? item.id.slice(0, 6)}
            </Text>
          </Pressable>
        );
      }}
    />
  );
}
