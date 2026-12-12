import { FlatList, Text, View } from 'react-native';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { isLightHex, resolveActivityColor } from '../theme/activityColor';
import { colors, radius, spacing, typography } from '../theme/tokens';
import { PressableScale } from './PressableScale';

export type PickerChipItem = { id: string; label: string; color?: string | null };

type Props = {
  items: PickerChipItem[];
  selectedId?: string;
  onSelect: (id: string) => void;
};

export function HorizontalPickerChips({ items, selectedId, onSelect }: Props) {
  const haptics = useFieldHaptics();

  const select = (id: string) => {
    if (id === selectedId) {
      return;
    }
    void haptics.selection();
    onSelect(id);
  };

  return (
    <FlatList
      horizontal
      data={items}
      keyExtractor={(item) => item.id}
      showsHorizontalScrollIndicator={false}
      style={{ marginTop: spacing.xs }}
      renderItem={({ item }) => {
        const active = selectedId === item.id;
        const accent = item.color ? resolveActivityColor(item.color) : null;
        const backgroundColor = active
          ? (accent ?? colors.ink)
          : colors.surfaceMuted;
        const labelColor = active
          ? (accent && isLightHex(accent) ? colors.ink : '#fff')
          : colors.text;

        return (
          <PressableScale
            onPress={() => select(item.id)}
            scaleTo={0.96}
            style={{
              flexDirection: 'row',
              alignItems: 'center',
              paddingHorizontal: 14,
              paddingVertical: 10,
              marginRight: spacing.xs,
              borderRadius: radius.pill,
              backgroundColor,
              gap: 8,
            }}
          >
            {accent && !active ? (
              <View
                style={{
                  width: 10,
                  height: 10,
                  borderRadius: 5,
                  backgroundColor: accent,
                }}
              />
            ) : null}
            <Text style={{ ...typography.caption, fontWeight: '600', color: labelColor }} numberOfLines={1}>
              {item.label}
            </Text>
          </PressableScale>
        );
      }}
    />
  );
}
