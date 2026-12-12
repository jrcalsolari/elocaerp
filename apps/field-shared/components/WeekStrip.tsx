import { useEffect } from 'react';
import { ScrollView, Text, View } from 'react-native';
import Animated, { useAnimatedStyle, useSharedValue, withSpring } from 'react-native-reanimated';
import { weekStripAround } from '../agenda';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, spacing, typography } from '../theme/tokens';
import { PressableScale } from './PressableScale';

type Props = {
  selectedDate: string;
  onSelectDate: (isoDate: string) => void;
  accent?: string;
  compact?: boolean;
};

type DayCellProps = {
  weekdayShort: string;
  dayNumber: number;
  isoDate: string;
  isToday: boolean;
  selected: boolean;
  accent: string;
  compact?: boolean;
  onPress: () => void;
};

function DayCell({ weekdayShort, dayNumber, isToday, selected, accent, compact = false, onPress }: DayCellProps) {
  const scale = useSharedValue(selected ? 1.06 : 1);

  useEffect(() => {
    scale.value = withSpring(selected ? 1.06 : 1, { damping: 14, stiffness: 220 });
  }, [scale, selected]);

  const circleStyle = useAnimatedStyle(() => ({
    transform: [{ scale: scale.value }],
  }));

  return (
    <PressableScale
      onPress={onPress}
      scaleTo={0.94}
      style={compact ? { alignItems: 'center', flex: 1 } : { alignItems: 'center', minWidth: 44 }}
    >
      <Text
        style={{
          ...typography.caption,
          fontSize: compact ? 10 : 11,
          textTransform: 'capitalize',
          color: selected ? colors.ink : colors.textMuted,
          marginBottom: compact ? 2 : 6,
          fontFamily: selected ? typography.subtitle.fontFamily : typography.caption.fontFamily,
        }}
      >
        {weekdayShort}
      </Text>
      <Animated.View
        style={[
          {
            width: compact ? 28 : 40,
            height: compact ? 28 : 40,
            borderRadius: compact ? 14 : 20,
            alignItems: 'center',
            justifyContent: 'center',
            backgroundColor: selected ? colors.ink : colors.surface,
            borderWidth: selected ? 0 : isToday ? 2 : 1,
            borderColor: isToday ? accent : colors.borderSubtle,
          },
          circleStyle,
        ]}
      >
        <Text
          style={{
            ...typography.subtitle,
            fontSize: compact ? 13 : 15,
            color: selected ? '#FFFFFF' : colors.text,
          }}
        >
          {dayNumber}
        </Text>
      </Animated.View>
      {isToday && !selected ? (
        <View style={{ width: 4, height: 4, borderRadius: 2, backgroundColor: accent, marginTop: compact ? 2 : 4 }} />
      ) : (
        <View style={{ height: compact ? 2 : 8 }} />
      )}
    </PressableScale>
  );
}

export function WeekStrip({ selectedDate, onSelectDate, accent = colors.primary, compact = false }: Props) {
  const days = weekStripAround(selectedDate);
  const haptics = useFieldHaptics();

  const pickDate = (isoDate: string) => {
    if (isoDate === selectedDate) {
      return;
    }
    void haptics.selection();
    onSelectDate(isoDate);
  };

  const cells = days.map((day) => (
    <DayCell
      key={day.isoDate}
      isoDate={day.isoDate}
      weekdayShort={day.weekdayShort}
      dayNumber={day.dayNumber}
      isToday={day.isToday}
      selected={day.isoDate === selectedDate}
      accent={accent}
      compact={compact}
      onPress={() => pickDate(day.isoDate)}
    />
  ));

  if (compact) {
    return <View style={{ flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-evenly' }}>{cells}</View>;
  }

  return (
    <ScrollView
      horizontal
      showsHorizontalScrollIndicator={false}
      contentContainerStyle={{ gap: spacing.sm, paddingVertical: spacing.xs }}
    >
      {cells}
    </ScrollView>
  );
}
