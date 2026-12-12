import { useMemo, useState } from 'react';
import { Modal, Pressable, ScrollView, Text, View } from 'react-native';
import { FontAwesome6 } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, radius, spacing, touchMinHeight, typography } from '../theme/tokens';
import { Button } from './Button';
import { FieldError } from './TextField';

export type DateTimeFieldMode = 'date' | 'time' | 'datetime';

type Props = {
  label?: string;
  value: string;
  onChange: (value: string) => void;
  mode?: DateTimeFieldMode;
  error?: string;
  disabled?: boolean;
};

const WEEKDAYS = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];
const MONTHS = [
  'janeiro',
  'fevereiro',
  'março',
  'abril',
  'maio',
  'junho',
  'julho',
  'agosto',
  'setembro',
  'outubro',
  'novembro',
  'dezembro',
];
const HOURS = Array.from({ length: 24 }, (_, hour) => hour);
const MINUTES = [0, 5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 55];

function pad(value: number): string {
  return String(value).padStart(2, '0');
}

function parseFieldValue(value: string, mode: DateTimeFieldMode): Date {
  const now = new Date();
  const trimmed = value.trim();
  if (!trimmed) {
    now.setSeconds(0, 0);
    return now;
  }

  if (mode === 'time') {
    const match = trimmed.match(/^(\d{1,2}):(\d{2})/);
    if (!match) {
      return now;
    }
    const next = new Date();
    next.setHours(Number(match[1]), Number(match[2]), 0, 0);
    return next;
  }

  const normalized = trimmed.replace(' ', 'T');
  const parsed = new Date(normalized.length === 10 ? `${normalized}T12:00:00` : normalized);
  if (Number.isNaN(parsed.getTime())) {
    return now;
  }
  parsed.setSeconds(0, 0);
  return parsed;
}

function formatStored(date: Date, mode: DateTimeFieldMode): string {
  const datePart = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  const timePart = `${pad(date.getHours())}:${pad(date.getMinutes())}`;
  if (mode === 'date') {
    return datePart;
  }
  if (mode === 'time') {
    return timePart;
  }
  return `${datePart} ${timePart}`;
}

function formatDisplay(value: string, mode: DateTimeFieldMode): string | null {
  if (!value.trim()) {
    return null;
  }
  const date = parseFieldValue(value, mode);
  const datePart = `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
  const timePart = `${pad(date.getHours())}:${pad(date.getMinutes())}`;
  if (mode === 'date') {
    return datePart;
  }
  if (mode === 'time') {
    return timePart;
  }
  return `${datePart} ${timePart}`;
}

function placeholderFor(mode: DateTimeFieldMode): string {
  if (mode === 'time') {
    return 'Selecionar hora';
  }
  if (mode === 'datetime') {
    return 'Selecionar data e hora';
  }
  return 'Selecionar data';
}

function monthMatrix(year: number, month: number): Array<Array<number | null>> {
  const leading = new Date(year, month, 1).getDay();
  const count = new Date(year, month + 1, 0).getDate();
  const cells: Array<number | null> = Array.from({ length: leading }, () => null);
  for (let day = 1; day <= count; day += 1) {
    cells.push(day);
  }
  while (cells.length % 7 !== 0) {
    cells.push(null);
  }
  const rows: Array<Array<number | null>> = [];
  for (let index = 0; index < cells.length; index += 7) {
    rows.push(cells.slice(index, index + 7));
  }
  return rows;
}

export function DateTimeField({ label, value, onChange, mode = 'date', error, disabled = false }: Props) {
  const insets = useSafeAreaInsets();
  const haptics = useFieldHaptics();
  const invalid = Boolean(error);
  const shown = formatDisplay(value, mode);
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(() => parseFieldValue(value, mode));

  const rows = useMemo(
    () => monthMatrix(draft.getFullYear(), draft.getMonth()),
    [draft],
  );

  const openPicker = () => {
    if (disabled) {
      return;
    }
    setDraft(parseFieldValue(value, mode));
    setOpen(true);
  };

  const shiftMonth = (delta: number) => {
    void haptics.selection();
    setDraft((current) => {
      const monthIndex = current.getMonth() + delta;
      const lastDay = new Date(current.getFullYear(), monthIndex + 1, 0).getDate();
      const day = Math.min(current.getDate(), lastDay);
      return new Date(current.getFullYear(), monthIndex, day, current.getHours(), current.getMinutes());
    });
  };

  const pickDay = (day: number) => {
    void haptics.selection();
    setDraft((current) => new Date(current.getFullYear(), current.getMonth(), day, current.getHours(), current.getMinutes()));
  };

  const pickHour = (hour: number) => {
    void haptics.selection();
    setDraft((current) => new Date(current.getFullYear(), current.getMonth(), current.getDate(), hour, current.getMinutes()));
  };

  const pickMinute = (minute: number) => {
    void haptics.selection();
    setDraft((current) => new Date(current.getFullYear(), current.getMonth(), current.getDate(), current.getHours(), minute));
  };

  const confirm = () => {
    void haptics.lightImpact();
    onChange(formatStored(draft, mode));
    setOpen(false);
  };

  const clear = () => {
    void haptics.selection();
    onChange('');
    setOpen(false);
  };

  const title = mode === 'time' ? 'Escolha a hora' : mode === 'datetime' ? 'Escolha data e hora' : 'Escolha a data';

  return (
    <View style={{ marginBottom: spacing.md }}>
      {label ? (
        <Text style={{ ...typography.label, marginBottom: spacing.xs, color: invalid ? colors.danger : colors.text }}>{label}</Text>
      ) : null}
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={shown ? `${label ?? 'Data'}: ${shown}` : placeholderFor(mode)}
        disabled={disabled}
        onPress={openPicker}
        style={{
          minHeight: touchMinHeight,
          borderWidth: invalid ? 2 : 0,
          borderColor: invalid ? colors.danger : 'transparent',
          borderRadius: radius.md,
          paddingHorizontal: spacing.md,
          backgroundColor: invalid ? '#FEF2F2' : colors.surfaceMuted,
          flexDirection: 'row',
          alignItems: 'center',
          justifyContent: 'space-between',
          gap: spacing.sm,
          opacity: disabled ? 0.6 : 1,
        }}
      >
        <Text
          numberOfLines={1}
          style={{
            ...typography.body,
            flex: 1,
            color: shown ? colors.text : invalid ? '#F5B4B4' : colors.textMuted,
          }}
        >
          {shown ?? placeholderFor(mode)}
        </Text>
        <FontAwesome6 name={mode === 'time' ? 'clock' : 'calendar-day'} size={16} color={invalid ? colors.danger : colors.textMuted} />
      </Pressable>
      <FieldError message={error} />

      <Modal visible={open} transparent animationType="slide" onRequestClose={() => setOpen(false)}>
        <View style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: colors.overlay }}>
          <Pressable style={{ flex: 1 }} onPress={() => setOpen(false)} accessibilityLabel="Fechar seletor" />
          <View
            style={{
              maxHeight: '88%',
              backgroundColor: colors.surface,
              borderTopLeftRadius: radius.xl,
              borderTopRightRadius: radius.xl,
              paddingTop: spacing.md,
              paddingBottom: Math.max(insets.bottom, spacing.md),
            }}
          >
            <Text style={{ ...typography.subtitle, paddingHorizontal: spacing.md, marginBottom: spacing.sm }}>{title}</Text>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingHorizontal: spacing.md, paddingBottom: spacing.md }}>
              {mode !== 'time' ? (
                <View style={{ marginBottom: spacing.md }}>
                  <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: spacing.sm }}>
                    <Pressable accessibilityLabel="Mês anterior" onPress={() => shiftMonth(-1)} style={{ minWidth: 44, minHeight: 44, alignItems: 'center', justifyContent: 'center' }}>
                      <FontAwesome6 name="chevron-left" size={14} color={colors.text} />
                    </Pressable>
                    <Text style={{ ...typography.body, fontWeight: '700', textTransform: 'capitalize' }}>
                      {MONTHS[draft.getMonth()]} {draft.getFullYear()}
                    </Text>
                    <Pressable accessibilityLabel="Próximo mês" onPress={() => shiftMonth(1)} style={{ minWidth: 44, minHeight: 44, alignItems: 'center', justifyContent: 'center' }}>
                      <FontAwesome6 name="chevron-right" size={14} color={colors.text} />
                    </Pressable>
                  </View>
                  <View style={{ flexDirection: 'row' }}>
                    {WEEKDAYS.map((day, index) => (
                      <Text key={`${day}-${index}`} style={{ flex: 1, textAlign: 'center', ...typography.caption, color: colors.textMuted }}>
                        {day}
                      </Text>
                    ))}
                  </View>
                  {rows.map((week, weekIndex) => (
                    <View key={weekIndex} style={{ flexDirection: 'row', marginTop: spacing.xs }}>
                      {week.map((day, dayIndex) => {
                        const selected = day === draft.getDate();
                        return (
                          <Pressable
                            key={`${weekIndex}-${dayIndex}`}
                            disabled={day == null}
                            accessibilityLabel={day ? `Dia ${day}` : undefined}
                            onPress={() => day != null && pickDay(day)}
                            style={{
                              flex: 1,
                              height: 40,
                              alignItems: 'center',
                              justifyContent: 'center',
                              borderRadius: 20,
                              backgroundColor: selected ? colors.ink : 'transparent',
                            }}
                          >
                            <Text style={{ ...typography.body, color: day == null ? 'transparent' : selected ? '#fff' : colors.text, fontWeight: selected ? '700' : '400' }}>
                              {day ?? ''}
                            </Text>
                          </Pressable>
                        );
                      })}
                    </View>
                  ))}
                </View>
              ) : null}

              {mode !== 'date' ? (
                <View style={{ gap: spacing.sm }}>
                  <Text style={{ ...typography.caption, color: colors.textMuted, textTransform: 'uppercase', letterSpacing: 0.8 }}>Hora</Text>
                  <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs }}>
                    {HOURS.map((hour) => {
                      const selected = hour === draft.getHours();
                      return (
                        <Pressable
                          key={hour}
                          accessibilityLabel={`Hora ${pad(hour)}`}
                          onPress={() => pickHour(hour)}
                          style={{
                            width: 52,
                            minHeight: 40,
                            borderRadius: radius.sm,
                            alignItems: 'center',
                            justifyContent: 'center',
                            backgroundColor: selected ? colors.ink : colors.surfaceMuted,
                          }}
                        >
                          <Text style={{ ...typography.body, color: selected ? '#fff' : colors.text, fontWeight: selected ? '700' : '500' }}>{pad(hour)}</Text>
                        </Pressable>
                      );
                    })}
                  </View>
                  <Text style={{ ...typography.caption, color: colors.textMuted, textTransform: 'uppercase', letterSpacing: 0.8, marginTop: spacing.sm }}>Minuto</Text>
                  <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs }}>
                    {MINUTES.map((minute) => {
                      const selected = minute === draft.getMinutes();
                      return (
                        <Pressable
                          key={minute}
                          accessibilityLabel={`Minuto ${pad(minute)}`}
                          onPress={() => pickMinute(minute)}
                          style={{
                            minWidth: 52,
                            minHeight: 40,
                            paddingHorizontal: spacing.sm,
                            borderRadius: radius.sm,
                            alignItems: 'center',
                            justifyContent: 'center',
                            backgroundColor: selected ? colors.ink : colors.surfaceMuted,
                          }}
                        >
                          <Text style={{ ...typography.body, color: selected ? '#fff' : colors.text, fontWeight: selected ? '700' : '500' }}>{pad(minute)}</Text>
                        </Pressable>
                      );
                    })}
                  </View>
                </View>
              ) : null}
            </ScrollView>
            <View style={{ paddingHorizontal: spacing.md, gap: spacing.sm }}>
              <Button label="Confirmar" onPress={confirm} fullWidth />
              {value.trim() ? <Button label="Limpar" variant="ghost" onPress={clear} fullWidth /> : null}
            </View>
          </View>
        </View>
      </Modal>
    </View>
  );
}
