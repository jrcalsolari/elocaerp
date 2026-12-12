import { useFocusEffect, useRoute, useNavigation } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import { useCallback, useEffect, useState } from 'react';
import { FontAwesome6 } from '@expo/vector-icons';
import { Image, Pressable, ScrollView, Text, View } from 'react-native';
import { Button } from '../../../field-shared/components/Button';
import { SuccessMomentOverlay, useSuccessMoment } from '../../../field-shared/components/SuccessMomentOverlay';
import { useFieldHaptics } from '../../../field-shared/hooks/useFieldHaptics';
import { DetailSection } from '../../../field-shared/components/DetailSection';
import { HorizontalPickerChips } from '../../../field-shared/components/HorizontalPickerChips';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { VisitDetailChrome } from '../../../field-shared/components/VisitDetailChrome';
import { SectionHeader } from '../../../field-shared/components/SectionHeader';
import { StatusChip } from '../../../field-shared/components/StatusChip';
import { DateTimeField } from '../../../field-shared/components/DateTimeField';
import { TextField } from '../../../field-shared/components/TextField';
import {
  VisitTransitionSheet,
  type ImpededTransitionPayload,
} from '../../../field-shared/components/VisitTransitionSheet';
import {
  formatAddress,
  formatScheduled,
  transitionCtaLabel,
  visitStatusLabel,
} from '../../../field-shared/fieldVisitUi';
import { fieldExpenseStatusLabel, fieldPendingStatusLabel } from '../../../field-shared/fieldStatusCatalog';
import { CustomerNoticeSheet } from '../../../field-shared/components/CustomerNoticeSheet';
import {
  notifyCustomerEnRoute,
  shareVisitTrackingLink,
  type CustomerNoticeReceipt,
} from '../../../field-shared/fieldShare';
import { resolveActivityColor } from '../../../field-shared/theme/activityColor';
import { statusColor } from '../../../field-shared/theme/statusColors';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { FieldStackParamList } from '../navigation/types';
import type { ManagerVisitDetailPayload, ManagerVisitExpenseRow } from '../types/managerVisitDetailPayload';

export type { ManagerVisitDetailPayload } from '../types/managerVisitDetailPayload';

export function VisitDetailScreen() {
  const route = useRoute<RouteProp<FieldStackParamList, 'VisitDetail'>>();
  const navigation = useNavigation();
  const { transitionVisit, openVisit, updateDispatch, technicians, client } = useManagerSession();
  const tenantAccent = colors.primary;

  const [detail, setDetail] = useState(route.params.initial);
  const visit = detail.data;
  const labels = detail.transition_labels ?? {};
  const transitions = detail.transition_statuses ?? [];
  const primary = transitions[0] ?? null;

  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [noticeOpen, setNoticeOpen] = useState(false);
  const [noticeSending, setNoticeSending] = useState(false);
  const [noticeReceipt, setNoticeReceipt] = useState<CustomerNoticeReceipt | null>(null);
  const [selectedTechId, setSelectedTechId] = useState<string | undefined>(
    visit.responsible_technician_id ?? visit.responsible_technician?.id ?? undefined,
  );
  const [scheduledInput, setScheduledInput] = useState(
    visit.scheduled_at ? visit.scheduled_at.replace('T', ' ').slice(0, 16) : '',
  );
  const [transitionSheet, setTransitionSheet] = useState<{ mode: 'impeded' | 'completed'; status: string } | null>(
    null,
  );
  const [attachmentPreviews, setAttachmentPreviews] = useState<
    { id: string; caption?: string | null; image_data: string; created_at?: string }[]
  >([]);
  const [commentBody, setCommentBody] = useState('');
  const [visitExpenses, setVisitExpenses] = useState<ManagerVisitExpenseRow[]>([]);
  const comments = detail.execution?.comments ?? [];
  const successMoment = useSuccessMoment(2200);
  const haptics = useFieldHaptics();

  useEffect(() => {
    const count = detail.execution?.expenses?.length ?? 0;
    if (count === 0) {
      setVisitExpenses([]);
      return;
    }
    void (async () => {
      try {
        const { data } = await client.get<{ data: ManagerVisitExpenseRow[] }>(`/field/visits/${visit.id}/expenses`);
        setVisitExpenses(data.data ?? []);
      } catch {
        setVisitExpenses(detail.execution?.expenses ?? []);
      }
    })();
  }, [client, detail.execution?.expenses, visit.id]);

  useEffect(() => {
    const count = detail.execution?.attachments?.length ?? 0;
    if (count === 0) {
      setAttachmentPreviews([]);
      return;
    }
    void (async () => {
      try {
        const { data } = await client.get<{
          data: { id: string; caption?: string | null; image_data: string; created_at?: string }[];
        }>(`/field/visits/${visit.id}/attachments`);
        setAttachmentPreviews(data.data ?? []);
      } catch {
        setAttachmentPreviews([]);
      }
    })();
  }, [client, detail.execution?.attachments?.length, visit.id]);

  const refresh = useCallback(async () => {
    const next = await openVisit(visit.id);
    if (next) {
      setDetail(next);
      setSelectedTechId(next.data.responsible_technician_id ?? next.data.responsible_technician?.id ?? undefined);
    }
  }, [openVisit, visit.id]);

  useFocusEffect(
    useCallback(() => {
      void refresh();
    }, [refresh]),
  );

  const executeTransition = useCallback(async (status: string, extra: Record<string, unknown> = {}) => {
    setBusy(true);
    setMessage('');
    const error = await transitionVisit(visit.id, status, extra);
    if (error) {
      setMessage(error);
    } else {
      setTransitionSheet(null);
      await refresh();
      setMessage(`Situação: ${visitStatusLabel(status, labels)}`);
      if (status === 'completed') {
        void haptics.success();
        successMoment.trigger();
      }
    }
    setBusy(false);
  }, [haptics, labels, refresh, successMoment, transitionVisit, visit.id]);

  const beginTransition = useCallback((status: string) => {
    if (status === 'impeded') {
      setTransitionSheet({ mode: 'impeded', status });
      return;
    }
    if (status === 'completed') {
      setTransitionSheet({ mode: 'completed', status });
      return;
    }
    void executeTransition(status);
  }, [executeTransition]);

  const canShareEnRoute = visit.status === 'en_route' || visit.status === 'in_progress';

  const sendCustomerNotice = async () => {
    setNoticeSending(true);
    const result = await notifyCustomerEnRoute(client, visit.id);
    setNoticeReceipt(result);
    setNoticeSending(false);
  };

  const shareTracking = async () => {
    setBusy(true);
    setMessage('');
    const error = await shareVisitTrackingLink(client, visit.id);
    if (error) {
      setMessage(error);
    } else {
      setMessage('Compartilhe o link pelo app escolhido.');
    }
    setBusy(false);
  };

  const postComment = async () => {
    const body = commentBody.trim();
    if (!body) {
      setMessage('Digite um comentário.');
      return;
    }
    setBusy(true);
    setMessage('');
    try {
      await client.post(`/field/visits/${visit.id}/comments`, { body });
      setCommentBody('');
      await refresh();
      setMessage('Comentário publicado.');
    } catch {
      setMessage('Não foi possível publicar o comentário.');
    } finally {
      setBusy(false);
    }
  };

  const saveDispatch = async () => {
    setBusy(true);
    setMessage('');
    const payload: { responsible_technician_id?: string | null; scheduled_at?: string | null } = {};
    if (selectedTechId) {
      payload.responsible_technician_id = selectedTechId;
    }
    if (scheduledInput.trim()) {
      payload.scheduled_at = scheduledInput.trim().replace(' ', 'T');
    }
    const error = await updateDispatch(visit.id, payload);
    if (error) {
      setMessage(error);
    } else {
      await refresh();
      setMessage('Despacho atualizado.');
    }
    setBusy(false);
  };

  const clientTitle = visit.client_name ?? visit.service_order?.number ?? 'Visita';
  const palette = statusColor(visit.status);
  const visitSubtitle = `${visit.service_order?.number ?? 'O.S.'}${visit.sequence != null ? ` · Visita #${visit.sequence}` : ''}`;

  return (
    <>
      <VisitDetailChrome
        title={clientTitle}
        subtitle={visitSubtitle}
        accentColor={palette.accent}
        onBack={() => navigation.goBack()}
        statusSlot={<StatusChip status={visit.status} labels={labels} />}
        footer={
          primary ? (
            <PrimaryFooterCTA
              label={transitionCtaLabel(primary, labels)}
              onPress={() => beginTransition(primary)}
              loading={busy}
              disabled={busy}
            />
          ) : null
        }
        scrollPaddingBottom={spacing.xxl}
      >
        <DetailSection title="O.S. e cliente">
          {visit.client_name ? <Text style={{ ...typography.subtitle }}>{visit.client_name}</Text> : null}
          {visit.activity_type?.name ? (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: spacing.sm }}>
              <View
                style={{
                  width: 10,
                  height: 10,
                  borderRadius: 5,
                  backgroundColor: resolveActivityColor(visit.activity_type.color),
                }}
              />
              <Text style={{ ...typography.label }}>{visit.activity_type.name}</Text>
            </View>
          ) : null}
          {visit.service_order?.notes ? (
            <Text style={{ ...typography.body, marginTop: spacing.sm, color: colors.textSecondary, lineHeight: 22 }}>
              {visit.service_order.notes}
            </Text>
          ) : null}
        </DetailSection>

        <DetailSection title="Despacho">
          <Text style={typography.caption}>Colaborador responsável</Text>
          <HorizontalPickerChips
            items={technicians.map((tech) => ({ id: tech.id, label: tech.name }))}
            selectedId={selectedTechId}
            onSelect={setSelectedTechId}
          />
          <DateTimeField
            label="Reagendar"
            mode="datetime"
            value={scheduledInput}
            onChange={setScheduledInput}
          />
          <View style={{ marginTop: spacing.sm }}>
            <Button label="Salvar despacho" onPress={saveDispatch} loading={busy} disabled={busy} fullWidth />
          </View>
        </DetailSection>

        <DetailSection title="Quando e onde">
          <Text style={typography.timeHero}>{formatScheduled(visit.scheduled_at)}</Text>
          <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.textMuted }}>
            Responsável: {visit.technician_name ?? visit.responsible_technician?.partner?.name ?? '—'}
          </Text>
          <Text style={{ ...typography.body, marginTop: spacing.md, lineHeight: 24 }}>
            {visit.address_label ?? formatAddress(visit.address as Parameters<typeof formatAddress>[0])}
          </Text>
          <View style={{ marginTop: spacing.md, gap: spacing.sm }}>
            <Button label="Link de acompanhamento ao cliente" variant="secondary" onPress={shareTracking} disabled={busy} fullWidth />
            {canShareEnRoute ? (
              <Button
                label="Avisar o cliente"
                variant="secondary"
                onPress={() => {
                  setNoticeReceipt(null);
                  setNoticeOpen(true);
                }}
                disabled={busy}
                fullWidth
              />
            ) : null}
          </View>
        </DetailSection>

        {visit.sla_dispatch_due_at || visit.sla_on_site_due_at ? (
          <DetailSection title="SLA">
            {visit.sla_dispatch_due_at ? (
              <Text style={typography.body}>Despacho: {formatScheduled(visit.sla_dispatch_due_at)}</Text>
            ) : null}
            {visit.sla_on_site_due_at ? (
              <Text style={{ ...typography.body, marginTop: spacing.xs }}>No local: {formatScheduled(visit.sla_on_site_due_at)}</Text>
            ) : null}
          </DetailSection>
        ) : null}

        {visit.impediment_notes ? (
          <DetailSection title="Impedimento">
            <Text style={{ ...typography.body, color: colors.danger }}>{visit.impediment_notes}</Text>
          </DetailSection>
        ) : null}

        {visit.signed_at ? (
          <DetailSection title="Assinatura">
            <Text style={{ ...typography.label, color: colors.success }}>Registrada em {formatScheduled(visit.signed_at)}</Text>
          </DetailSection>
        ) : null}

        {(detail.completion_checklist?.length ?? 0) > 0 ? (
          <DetailSection title="Checklist de conclusão">
            {detail.completion_checklist?.map((item, index) => (
              <View
                key={item.key}
                style={{
                  flexDirection: 'row',
                  alignItems: 'flex-start',
                  gap: spacing.sm,
                  paddingVertical: spacing.sm,
                  borderTopWidth: index === 0 ? 0 : 1,
                  borderTopColor: colors.surfaceMuted,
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
                  <Text style={{ color: item.done ? '#fff' : colors.textMuted, fontWeight: '700' }}>{item.done ? '✓' : '·'}</Text>
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={typography.body}>{item.label}</Text>
                  <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>
                    {item.required ? 'Obrigatório' : 'Opcional'} · {item.done ? 'Concluído' : 'Pendente'}
                  </Text>
                </View>
              </View>
            ))}
          </DetailSection>
        ) : null}

        {(detail.execution?.form_submissions?.length ?? 0) > 0 ? (
          <DetailSection title="Formulários enviados">
            {detail.execution?.form_submissions?.map((row, index) => (
              <View
                key={row.id}
                style={{
                  paddingVertical: spacing.sm,
                  borderTopWidth: index === 0 ? 0 : 1,
                  borderTopColor: colors.surfaceMuted,
                }}
              >
                <Text style={typography.subtitle}>{row.template_name ?? 'Formulário'}</Text>
                <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>
                  {row.context} · {formatScheduled(row.created_at)}
                </Text>
                {row.answers && Object.keys(row.answers).length > 0 ? (
                  <Text style={{ ...typography.caption, marginTop: 4, color: colors.textSecondary }}>
                    {Object.entries(row.answers)
                      .slice(0, 4)
                      .map(([key, value]) => `${key}: ${String(value)}`)
                      .join(' · ')}
                  </Text>
                ) : null}
              </View>
            ))}
          </DetailSection>
        ) : null}

        {(detail.execution?.attachments?.length ?? 0) > 0 ? (
          <DetailSection title="Evidências · fotos">
            <ScrollView horizontal showsHorizontalScrollIndicator={false}>
              {attachmentPreviews.map((row) => (
                <View key={row.id} style={{ marginRight: spacing.sm, width: 128 }}>
                  <Image
                    source={{ uri: row.image_data }}
                    style={{ width: 128, height: 128, borderRadius: radius.lg, backgroundColor: colors.surfaceMuted }}
                    accessibilityLabel={row.caption ?? 'Foto da visita'}
                  />
                  <Text style={{ ...typography.caption, marginTop: 4 }} numberOfLines={2}>
                    {row.caption?.trim() || formatScheduled(row.created_at)}
                  </Text>
                </View>
              ))}
            </ScrollView>
          </DetailSection>
        ) : null}

        <DetailSection title="Comentários da equipe">
          {comments.length === 0 ? (
            <Text style={{ ...typography.body, color: colors.textMuted }}>Nenhum comentário ainda.</Text>
          ) : (
            comments.map((row, index) => (
              <View
                key={row.id}
                style={{
                  paddingVertical: spacing.sm,
                  borderTopWidth: index === 0 ? 0 : 1,
                  borderTopColor: colors.surfaceMuted,
                }}
              >
                <Text style={typography.body}>{row.body}</Text>
                <Text style={{ ...typography.caption, marginTop: 4, color: colors.textMuted }}>
                  {row.user_name ?? 'Usuário'} · {formatScheduled(row.created_at)}
                </Text>
              </View>
            ))
          )}
          <TextField
            label="Novo comentário"
            value={commentBody}
            onChangeText={setCommentBody}
            placeholder="Mensagem para a equipe…"
            multiline
          />
          <View style={{ marginTop: spacing.sm }}>
            <Button label="Publicar comentário" variant="secondary" onPress={postComment} loading={busy} disabled={busy} fullWidth />
          </View>
        </DetailSection>

        {visitExpenses.length > 0 ? (
          <DetailSection title="Despesas">
            {visitExpenses.map((row, index) => (
              <View
                key={row.id}
                style={{
                  paddingVertical: spacing.sm,
                  borderTopWidth: index === 0 ? 0 : 1,
                  borderTopColor: colors.surfaceMuted,
                }}
              >
                <Text style={typography.timeHero}>R$ {row.amount.toFixed(2)}</Text>
                {row.description ? <Text style={{ ...typography.body, marginTop: 2 }}>{row.description}</Text> : null}
                <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>
                  {row.status ? fieldExpenseStatusLabel(row.status) : '—'}
                  {row.has_receipt ? ' · Comprovante' : ''}
                  {row.created_at ? ` · ${formatScheduled(row.created_at)}` : ''}
                </Text>
                {row.receipt_image ? (
                  <Image
                    source={{ uri: row.receipt_image }}
                    style={{
                      marginTop: spacing.sm,
                      width: '100%',
                      height: 180,
                      borderRadius: radius.md,
                      backgroundColor: colors.surfaceMuted,
                    }}
                    resizeMode="contain"
                    accessibilityLabel="Comprovante da despesa"
                  />
                ) : null}
              </View>
            ))}
          </DetailSection>
        ) : null}

        {(detail.execution?.pendings?.length ?? 0) > 0 ? (
          <DetailSection title="Pendências">
            {detail.execution?.pendings?.map((row, index) => (
              <View
                key={row.id}
                style={{
                  paddingVertical: spacing.sm,
                  borderTopWidth: index === 0 ? 0 : 1,
                  borderTopColor: colors.surfaceMuted,
                }}
              >
                <Text style={typography.subtitle}>{row.title}</Text>
                {row.description ? <Text style={{ ...typography.caption, marginTop: 2 }}>{row.description}</Text> : null}
                <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>
                  {fieldPendingStatusLabel(row.status)}
                  {row.due_at ? ` · Prazo ${formatScheduled(row.due_at)}` : ''}
                </Text>
              </View>
            ))}
          </DetailSection>
        ) : null}

        {(visit.status_events?.length ?? 0) > 0 ? (
          <DetailSection title="Histórico de status">
            {visit.status_events?.map((event, index) => (
              <View
                key={event.id}
                style={{
                  paddingVertical: spacing.sm,
                  borderTopWidth: index === 0 ? 0 : 1,
                  borderTopColor: colors.surfaceMuted,
                }}
              >
                <Text style={typography.body}>
                  {event.from_status ? visitStatusLabel(event.from_status, labels) : '—'} →{' '}
                  {event.to_status ? visitStatusLabel(event.to_status, labels) : '—'}
                </Text>
                <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>
                  {formatScheduled(event.created_at)}
                </Text>
              </View>
            ))}
          </DetailSection>
        ) : null}

        {transitions.length > 1 ? (
          <View>
            <SectionHeader title="Outras transições" />
            <ScrollView horizontal showsHorizontalScrollIndicator={false}>
              {transitions.slice(1).map((status) => (
                <Pressable
                  key={status}
                  onPress={() => beginTransition(status)}
                  disabled={busy}
                  style={{
                    backgroundColor: colors.ink,
                    paddingHorizontal: 16,
                    paddingVertical: 12,
                    borderRadius: radius.pill,
                    marginRight: spacing.sm,
                    minHeight: 48,
                    justifyContent: 'center',
                  }}
                >
                  <Text style={{ color: '#fff', fontWeight: '600' }}>{transitionCtaLabel(status, labels)}</Text>
                </Pressable>
              ))}
            </ScrollView>
          </View>
        ) : null}

        {message ? (
          <Text style={{ ...typography.caption, marginTop: spacing.md, color: colors.textSecondary, textAlign: 'center' }}>
            {message}
          </Text>
        ) : null}
      </VisitDetailChrome>

      <CustomerNoticeSheet
        visible={noticeOpen}
        onSite={visit.status === 'in_progress'}
        customerName={visit.client_name}
        customerEmail={visit.customer_email}
        serviceOrderNumber={visit.service_order?.number}
        sending={noticeSending}
        receipt={noticeReceipt}
        onDismiss={() => {
          setNoticeOpen(false);
          setNoticeReceipt(null);
        }}
        onSend={() => void sendCustomerNotice()}
      />

      <VisitTransitionSheet
        visible={transitionSheet !== null}
        mode={transitionSheet?.mode ?? 'completed'}
        loading={busy}
        accentColor={tenantAccent}
        completionChecklist={detail.completion_checklist ?? []}
        onDismiss={() => setTransitionSheet(null)}
        onConfirmImpeded={(payload: ImpededTransitionPayload) => {
          const extra: Record<string, unknown> = {
            impediment_notes: payload.impediment_notes,
            schedule_return: payload.schedule_return,
          };
          if (payload.return_scheduled_at) {
            extra.return_scheduled_at = payload.return_scheduled_at.replace(' ', 'T');
          }
          void executeTransition('impeded', extra);
        }}
        onConfirmCompleted={() => {
          if (transitionSheet?.status) {
            void executeTransition(transitionSheet.status);
          }
        }}
      />

      <SuccessMomentOverlay
        visible={successMoment.visible}
        title="Visita encerrada"
        subtitle="Despacho atualizado para a equipe."
        accentColor={tenantAccent}
      />
    </>
  );
}
