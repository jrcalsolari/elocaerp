import { useEffect, useState } from 'react';
import { Modal, Pressable, Switch, Text, View } from 'react-native';
import Animated, { FadeInDown } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { buttonIcons } from '../icons';
import { transitionButtonIcon } from '../fieldVisitUi';
import { Button } from './Button';
import { DateTimeField } from './DateTimeField';
import { FadeInUp } from './FadeInUp';
import { GlassChrome } from './GlassSurface';
import { SheetHandle } from './SheetHandle';
import { TextField } from './TextField';

export type ImpededTransitionPayload = {
  impediment_notes: string;
  schedule_return: boolean;
  return_scheduled_at: string | null;
};

export type CompletionChecklistItem = {
  key: string;
  label: string;
  required?: boolean;
  done: boolean;
};

type Props = {
  visible: boolean;
  mode: 'impeded' | 'completed';
  loading?: boolean;
  accentColor?: string;
  completionChecklist?: CompletionChecklistItem[];
  onDismiss: () => void;
  onConfirmImpeded: (payload: ImpededTransitionPayload) => void;
  onConfirmCompleted: () => void;
};

export function VisitTransitionSheet({
  visible,
  mode,
  loading,
  accentColor = colors.primary,
  onDismiss,
  onConfirmImpeded,
  onConfirmCompleted,
  completionChecklist = [],
}: Props) {
  const insets = useSafeAreaInsets();
  const haptics = useFieldHaptics();
  const blockingRequired = completionChecklist.filter((item) => item.required && !item.done);
  const [notes, setNotes] = useState('');
  const [scheduleReturn, setScheduleReturn] = useState(false);
  const [returnAt, setReturnAt] = useState('');

  useEffect(() => {
    if (visible) {
      setNotes('');
      setScheduleReturn(false);
      setReturnAt('');
    }
  }, [visible, mode]);

  const title = mode === 'impeded' ? 'Registrar impedimento' : 'Concluir atividade';
  const kicker = mode === 'impeded' ? 'Operação' : 'Encerramento';

  const confirmImpeded = () => {
    void haptics.lightImpact();
    onConfirmImpeded({
      impediment_notes: notes.trim(),
      schedule_return: scheduleReturn,
      return_scheduled_at: scheduleReturn && returnAt.trim() ? returnAt.trim() : null,
    });
  };

  const confirmCompleted = () => {
    void haptics.success();
    onConfirmCompleted();
  };

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onDismiss}>
      <Pressable
        style={{ flex: 1, backgroundColor: colors.overlay, justifyContent: 'flex-end' }}
        onPress={onDismiss}
      >
        <Pressable onPress={(e) => e.stopPropagation()} style={{ borderTopLeftRadius: radius.xl, borderTopRightRadius: radius.xl, overflow: 'hidden' }}>
          <GlassChrome
            style={{
              paddingHorizontal: spacing.md,
              paddingTop: spacing.sm,
              paddingBottom: Math.max(insets.bottom, spacing.xl),
              ...shadow.elevated,
            }}
          >
            <SheetHandle />
            <Animated.View entering={FadeInDown.springify().damping(18)}>
              <View style={{ height: 3, width: 48, borderRadius: 2, backgroundColor: accentColor, marginBottom: spacing.sm, opacity: 0.85 }} />
              <Text style={{ ...typography.caption, color: colors.textMuted, letterSpacing: 1.1, textTransform: 'uppercase' }}>
                {kicker}
              </Text>
              <Text style={{ ...typography.displayHero, fontSize: 26, marginTop: spacing.xs }}>{title}</Text>

              {mode === 'impeded' ? (
                <>
                  <Text style={{ ...typography.body, marginTop: spacing.sm, color: colors.textSecondary }}>
                    Descreva o motivo. Opcionalmente agende uma visita de retorno.
                  </Text>
                  <View style={{ marginTop: spacing.md }}>
                    <TextField
                      label="Observações *"
                      value={notes}
                      onChangeText={setNotes}
                      multiline
                      placeholder="Ex.: cliente ausente, acesso bloqueado…"
                      style={{ minHeight: 96, textAlignVertical: 'top' }}
                    />
                  </View>
                  <View
                    style={{
                      flexDirection: 'row',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      padding: spacing.md,
                      borderRadius: radius.md,
                      backgroundColor: colors.surfaceMuted,
                      marginTop: spacing.md,
                      marginBottom: spacing.md,
                    }}
                  >
                    <Text style={{ ...typography.body, flex: 1, paddingRight: spacing.sm }}>Agendar visita de retorno</Text>
                    <Switch
                      value={scheduleReturn}
                      onValueChange={(next) => {
                        void haptics.selection();
                        setScheduleReturn(next);
                      }}
                      trackColor={{ true: accentColor, false: colors.borderSubtle }}
                    />
                  </View>
                  {scheduleReturn ? (
                    <DateTimeField
                      label="Data e hora do retorno"
                      mode="datetime"
                      value={returnAt}
                      onChange={setReturnAt}
                    />
                  ) : null}
                  <Button
                    label="Confirmar impedimento"
                    variant="warning"
                    icon={transitionButtonIcon('impeded')}
                    loading={loading}
                    disabled={loading || notes.trim().length < 3}
                    fullWidth
                    onPress={confirmImpeded}
                  />
                </>
              ) : (
                <>
                  {completionChecklist.length > 0 ? (
                    <View style={{ marginTop: spacing.md, marginBottom: spacing.sm }}>
                      {completionChecklist.map((item, index) => (
                        <FadeInUp key={item.key} delay={index * 40}>
                          <View
                            style={{
                              flexDirection: 'row',
                              alignItems: 'center',
                              gap: spacing.sm,
                              paddingVertical: spacing.sm,
                              borderTopWidth: index === 0 ? 0 : 1,
                              borderTopColor: colors.borderSubtle,
                            }}
                          >
                            <View
                              style={{
                                width: 28,
                                height: 28,
                                borderRadius: 14,
                                backgroundColor: item.done ? colors.success : colors.surfaceMuted,
                                alignItems: 'center',
                                justifyContent: 'center',
                              }}
                            >
                              <Text style={{ color: item.done ? '#fff' : colors.textMuted, fontWeight: '700' }}>
                                {item.done ? '✓' : '·'}
                              </Text>
                            </View>
                            <Text style={{ ...typography.body, flex: 1 }}>
                              {item.label}
                              {item.required ? ' *' : ''}
                            </Text>
                          </View>
                        </FadeInUp>
                      ))}
                    </View>
                  ) : null}
                  {blockingRequired.length > 0 ? (
                    <Text style={{ ...typography.body, marginTop: spacing.sm, marginBottom: spacing.md, color: colors.danger }}>
                      Conclua os itens obrigatórios antes de fechar a visita.
                    </Text>
                  ) : (
                    <Text style={{ ...typography.body, marginTop: spacing.sm, marginBottom: spacing.md, color: colors.textSecondary }}>
                      {completionChecklist.find((i) => i.key === 'signature' && !i.done)
                        ? 'Assinatura ainda não registrada. Você pode concluir mesmo assim se o cliente não assinar.'
                        : 'Confirme para marcar a visita como concluída.'}
                    </Text>
                  )}
                  <Button
                    label="Concluir visita"
                    variant="success"
                    icon={transitionButtonIcon('completed')}
                    loading={loading}
                    disabled={loading || blockingRequired.length > 0}
                    fullWidth
                    onPress={confirmCompleted}
                  />
                </>
              )}

              <View style={{ marginTop: spacing.sm }}>
                <Button
                  label="Cancelar"
                  variant="danger"
                  icon={buttonIcons.cancel}
                  disabled={loading}
                  onPress={onDismiss}
                  fullWidth
                />
              </View>
            </Animated.View>
          </GlassChrome>
        </Pressable>
      </Pressable>
    </Modal>
  );
}
