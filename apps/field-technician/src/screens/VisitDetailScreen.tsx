import { FontAwesome6 } from '@expo/vector-icons';
import axios, { type AxiosInstance } from 'axios';
import * as Haptics from 'expo-haptics';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Image,
  Linking,
  Platform,
  Pressable,
  ScrollView,
  Text,
  View,
} from 'react-native';
import { Button } from '../../../field-shared/components/Button';
import { SuccessMomentOverlay, useSuccessMoment } from '../../../field-shared/components/SuccessMomentOverlay';
import { DetailSection } from '../../../field-shared/components/DetailSection';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { SectionHeader } from '../../../field-shared/components/SectionHeader';
import { FieldFormRenderer, type FormFieldSchema } from '../../../field-shared/components/FieldFormRenderer';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { VisitDetailChrome } from '../../../field-shared/components/VisitDetailChrome';
import { StatusChip } from '../../../field-shared/components/StatusChip';
import { VisitMenuRow } from '../../../field-shared/components/VisitMenuRow';
import {
  VisitTransitionSheet,
  type CompletionChecklistItem,
  type ImpededTransitionPayload,
} from '../../../field-shared/components/VisitTransitionSheet';
import {
  formatAddress,
  formatBrl,
  formatScheduled,
  haversineMeters,
  transitionButtonIcon,
  transitionButtonVariant,
  transitionCtaLabel,
  visitStatusLabel,
} from '../../../field-shared/fieldVisitUi';
import { fieldExpenseStatusLabel } from '../../../field-shared/fieldStatusCatalog';
import { buttonIcons } from '../../../field-shared/icons';
import { visitCoord } from '../../../field-shared/mapGeo';
import { CustomerNoticeSheet } from '../../../field-shared/components/CustomerNoticeSheet';
import {
  notifyCustomerEnRoute,
  shareMapsUrl,
  shareVisitTrackingLink,
  type CustomerNoticeReceipt,
} from '../../../field-shared/fieldShare';
import { visitMenuIcons } from '../../../field-shared/icons';
import { formatHttpError, laravelFieldErrors } from '../../../field-shared/httpErrors';
import { resolveActivityColor } from '../../../field-shared/theme/activityColor';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { statusColor } from '../../../field-shared/theme/statusColors';
import { SignatureCaptureModal } from '../components/SignatureCaptureModal';
import { captureVisitPhoto } from '../media/captureVisitPhoto';
import type { FieldVisitDetail, VisitDetailPayload, VisitFormTemplate } from '../types/visitDetailPayload';

type FormTemplate = VisitFormTemplate;
type Visit = FieldVisitDetail;

type Props = {
  detail: VisitDetailPayload;
  client: AxiosInstance;
  onBack: () => void;
  onUpdated: () => Promise<void>;
  onQueueTransition: (visitId: string, status: string, context?: Record<string, unknown>) => Promise<void>;
  /** Sem rede ou modo offline manual — enfileirar em vez de POST imediato. */
  queueWrites?: boolean;
  onUploadAttachment: (payload: {
    field_visit_id: string;
    image_data: string;
    caption?: string;
  }) => Promise<string | null>;
  checkInRadiusM?: number;
  allowOutOfOrderStart?: boolean;
  allowPhotoGallery?: boolean;
  onOpenPendings?: () => void;
  onOpenExpenses?: () => void;
  /** Incrementado pelo wrapper ao focar a tela (refresh despesas/fotos). */
  focusRefreshKey?: number;
  accentColor?: string;
  onNavigateToVisit?: () => void;
  onOpenServiceOrder?: () => void;
};

function transitionChipBackground(status: string): string {
  switch (transitionButtonVariant(status)) {
    case 'success':
      return colors.success;
    case 'warning':
      return colors.warning;
    case 'danger':
      return colors.danger;
    case 'secondary':
      return colors.surfaceMuted;
    default:
      return colors.ink;
  }
}

function transitionChipTextColor(status: string): string {
  const variant = transitionButtonVariant(status);
  return variant === 'secondary' ? colors.ink : '#FFFFFF';
}

function emptyAnswers(schema: FormFieldSchema[]): Record<string, unknown> {
  const answers: Record<string, unknown> = {};
  for (const field of schema) {
    const key = field.key ?? '';
    if (!key) {
      continue;
    }
    answers[key] = field.type === 'boolean' ? false : '';
  }
  return answers;
}

async function readDevicePosition(): Promise<{ latitude: number; longitude: number } | null> {
  try {
    const Location = await import('expo-location');
    const permission = await Location.requestForegroundPermissionsAsync();
    if (permission.status !== 'granted') {
      return null;
    }
    const position = await Promise.race([
      Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced }),
      new Promise<null>((resolve) => {
        setTimeout(() => resolve(null), 8000);
      }),
    ]);
    if (!position) {
      return null;
    }
    return { latitude: position.coords.latitude, longitude: position.coords.longitude };
  } catch {
    return null;
  }
}

function mapsUrl(address: Visit['address']): string | null {
  if (!address) {
    return null;
  }
  if (address.latitude != null && address.longitude != null) {
    return `https://www.google.com/maps/search/?api=1&query=${address.latitude},${address.longitude}`;
  }
  const q = formatAddress(address);
  if (q === 'Endereço não informado') {
    return null;
  }
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(q)}`;
}

export function VisitDetailScreen({
  detail,
  client,
  onBack,
  onUpdated,
  onQueueTransition,
  queueWrites = false,
  onUploadAttachment,
  checkInRadiusM = 300,
  allowOutOfOrderStart = true,
  allowPhotoGallery = true,
  onOpenPendings,
  onOpenExpenses,
  focusRefreshKey = 0,
  accentColor = colors.primary,
  onNavigateToVisit,
  onOpenServiceOrder,
}: Props) {
  const visit = detail.data;
  const transitions = detail.transition_statuses ?? [];
  const labels = detail.transition_labels ?? {};
  const templates = detail.form_templates ?? [];
  const completionChecklist = detail.completion_checklist ?? [];
  const primaryStatus = transitions[0] ?? null;
  const signatureResolver = useRef<((value: string | null) => void) | null>(null);
  const [signatureModalVisible, setSignatureModalVisible] = useState(false);
  const [signatureNote, setSignatureNote] = useState('');
  const palette = statusColor(visit.status);

  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [noticeOpen, setNoticeOpen] = useState(false);
  const [noticeSending, setNoticeSending] = useState(false);
  const [noticeReceipt, setNoticeReceipt] = useState<CustomerNoticeReceipt | null>(null);
  const [menuOpen, setMenuOpen] = useState(false);
  const successMoment = useSuccessMoment(2200);
  const [transitionSheet, setTransitionSheet] = useState<{
    mode: 'impeded' | 'completed';
    status: string;
  } | null>(null);
  const [formErrors, setFormErrors] = useState<Record<string, Record<string, string>>>({});
  const [formAnswers, setFormAnswers] = useState<Record<string, Record<string, unknown>>>(() => {
    const initial: Record<string, Record<string, unknown>> = {};
    for (const template of templates) {
      initial[template.id] = {
        ...emptyAnswers(template.schema ?? []),
        ...(template.answers ?? {}),
      };
    }
    return initial;
  });
  const [attachments, setAttachments] = useState<
    { id: string; caption?: string | null; image_data: string; created_at?: string }[]
  >([]);
  const [visitExpenses, setVisitExpenses] = useState<
    { id: string; amount: number; description?: string | null; status?: string; has_receipt?: boolean }[]
  >([]);

  const signed = Boolean(visit.signed_at || visit.customer_signature);
  const openMaps = mapsUrl(visit.address);
  const hasInAppNav = visitCoord({
    latitude: visit.address?.latitude,
    longitude: visit.address?.longitude,
  }) != null;

  const pickPhoto = useCallback(
    () => captureVisitPhoto({ allowGallery: allowPhotoGallery }),
    [allowPhotoGallery],
  );

  const showAgendaOrderHint =
    !allowOutOfOrderStart &&
    visit.is_next_in_agenda === false &&
    (visit.status === 'pending' || visit.status === 'scheduled');

  const executeTransition = useCallback(async (status: string, extra: Record<string, unknown> = {}) => {
    setBusy(true);
    setMessage('');
    try {
      const payload: Record<string, unknown> = { status, ...extra };

      if (status === 'in_progress') {
        const pos = await Promise.race([
          readDevicePosition(),
          new Promise<null>((resolve) => {
            setTimeout(() => resolve(null), 8000);
          }),
        ]);
        const lat = visit.address?.latitude;
        const lng = visit.address?.longitude;
        if (pos) {
          payload.latitude = pos.latitude;
          payload.longitude = pos.longitude;
          if (lat != null && lng != null) {
            const distance = haversineMeters(pos, { latitude: lat, longitude: lng });
            payload.distance_to_site_meters = Math.round(distance);
            if (distance > checkInRadiusM) {
              const proceed = await new Promise<boolean>((resolve) => {
                Alert.alert(
                  'Fora do raio de check-in',
                  `Você está a ${Math.round(distance)} m do endereço (referência ${checkInRadiusM} m). Deseja iniciar o atendimento mesmo assim?`,
                  [
                    { text: 'Cancelar', style: 'cancel', onPress: () => resolve(false) },
                    { text: 'Continuar', onPress: () => resolve(true) },
                  ],
                );
              });
              if (!proceed) {
                return;
              }
            }
          }
        }
      }

      if (queueWrites) {
        await onQueueTransition(visit.id, status, payload);
        setTransitionSheet(null);
        setMessage(`Situação guardada no aparelho: ${visitStatusLabel(status, labels)}`);
        return;
      }

      await client.post(`/field/visits/${visit.id}/transition`, payload);
      if (Platform.OS !== 'web') {
        await Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
        if (status === 'completed') {
          await Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium);
        }
      }
      if (status === 'completed') {
        successMoment.trigger();
      }
      setTransitionSheet(null);
      await onUpdated();
      setMessage(`Situação atualizada: ${visitStatusLabel(status, labels)}`);
    } catch (error) {
      if (axios.isAxiosError(error) && !error.response) {
        await onQueueTransition(visit.id, status, { status, ...extra });
        setTransitionSheet(null);
        setMessage('Sem rede. A situação foi guardada no aparelho.');
        return;
      }
      setMessage(formatHttpError(error, 'Não foi possível alterar a situação.'));
    } finally {
      setBusy(false);
    }
  }, [
    checkInRadiusM,
    client,
    labels,
    onQueueTransition,
    onUpdated,
    queueWrites,
    visit.address?.latitude,
    visit.address?.longitude,
    visit.id,
    successMoment,
  ]);

  const captureSignature = useCallback((): Promise<string | null> => {
    return new Promise((resolve) => {
      signatureResolver.current = resolve;
      setSignatureModalVisible(true);
    });
  }, []);

  const beginTransition = useCallback((status: string) => {
    if (
      (status === 'en_route' || status === 'in_progress') &&
      !allowOutOfOrderStart &&
      visit.is_next_in_agenda === false
    ) {
      Alert.alert(
        'Ordem da agenda',
        'Conclua ou avance as visitas anteriores neste dia antes de iniciar esta.',
      );
      return;
    }
    if (status === 'impeded') {
      setTransitionSheet({ mode: 'impeded', status });
      return;
    }
    if (status === 'completed') {
      setTransitionSheet({ mode: 'completed', status });
      return;
    }
    void executeTransition(status);
  }, [allowOutOfOrderStart, executeTransition, visit.is_next_in_agenda]);

  const confirmImpeded = useCallback((payload: ImpededTransitionPayload) => {
    const extra: Record<string, unknown> = {
      impediment_notes: payload.impediment_notes,
      schedule_return: payload.schedule_return,
    };
    if (payload.return_scheduled_at) {
      extra.return_scheduled_at = payload.return_scheduled_at.replace(' ', 'T');
    }
    void executeTransition('impeded', extra);
  }, [executeTransition]);

  const signVisit = useCallback(async () => {
    const signature = await captureSignature();
    if (!signature) {
      return;
    }
    setBusy(true);
    setSignatureNote('');
    try {
      await client.post(`/field/visits/${visit.id}/sign`, { signature });
      await onUpdated();
      setSignatureNote('Assinatura registrada.');
    } catch (error) {
      setSignatureNote(formatHttpError(error, 'Falha ao registrar assinatura.'));
    } finally {
      setBusy(false);
    }
  }, [captureSignature, client, onUpdated, visit.id]);

  const submitForm = useCallback(async (template: FormTemplate) => {
    const answers = formAnswers[template.id] ?? {};
    const next: Record<string, string> = {};
    for (const field of template.schema ?? []) {
      const key = field.key ?? '';
      if (!key || !field.required || field.type === 'boolean') {
        continue;
      }
      const value = answers[key];
      if (value == null || String(value).trim() === '') {
        next[key] = 'Preencha este campo.';
      }
    }
    setFormErrors((current) => ({ ...current, [template.id]: next }));
    if (Object.keys(next).length > 0) {
      return;
    }
    setBusy(true);
    setMessage('');
    try {
      await client.post(`/field/visits/${visit.id}/forms`, {
        field_form_template_id: template.id,
        context: 'complete',
        answers,
      });
      await onUpdated();
      setMessage(`Formulário "${template.name}" enviado.`);
    } catch (error) {
      const mapped = laravelFieldErrors(error);
      if (Object.keys(mapped).length > 0) {
        setFormErrors((current) => ({ ...current, [template.id]: mapped }));
      } else {
        setMessage(formatHttpError(error, 'Falha ao enviar formulário.'));
      }
    } finally {
      setBusy(false);
    }
  }, [client, formAnswers, onUpdated, visit.id]);

  const loadAttachments = useCallback(async () => {
    try {
      const { data } = await client.get<{
        data: { id: string; caption?: string | null; image_data: string; created_at?: string }[];
      }>(`/field/visits/${visit.id}/attachments`);
      setAttachments(data.data ?? []);
    } catch {
      setAttachments([]);
    }
  }, [client, visit.id]);

  useEffect(() => {
    void loadAttachments();
  }, [loadAttachments]);

  const loadVisitExpenses = useCallback(async () => {
    try {
      const { data } = await client.get<{
        data: { id: string; amount: number; description?: string | null; status?: string; has_receipt?: boolean }[];
      }>(`/field/visits/${visit.id}/expenses`);
      setVisitExpenses(data.data ?? []);
    } catch {
      setVisitExpenses([]);
    }
  }, [client, visit.id]);

  useEffect(() => {
    void loadVisitExpenses();
  }, [loadVisitExpenses]);

  useEffect(() => {
    if (focusRefreshKey < 1) {
      return;
    }
    void loadVisitExpenses();
    void loadAttachments();
  }, [focusRefreshKey, loadAttachments, loadVisitExpenses]);

  const shareTracking = useCallback(async () => {
    setMessage('');
    const error = await shareVisitTrackingLink(client, visit.id);
    if (error) {
      setMessage(error);
    }
  }, [client, visit.id]);

  const canShareEnRoute = visit.status === 'en_route' || visit.status === 'in_progress';

  const sendCustomerNotice = useCallback(async () => {
    setNoticeSending(true);
    const result = await notifyCustomerEnRoute(client, visit.id);
    setNoticeReceipt(result);
    setNoticeSending(false);
  }, [client, visit.id]);

  const shareLocation = useCallback(async () => {
    if (!openMaps) {
      setMessage('Endereço sem coordenadas para compartilhar.');
      return;
    }
    setMessage('');
    try {
      await shareMapsUrl(openMaps, `Local do atendimento — ${visit.service_order?.number ?? 'visita'}`);
    } catch {
      setMessage('Não foi possível abrir o compartilhamento.');
    }
  }, [openMaps, visit.service_order?.number]);

  const uploadVisitAttachment = useCallback(async () => {
    const imageData = await pickPhoto();
    if (!imageData) {
      return;
    }
    setBusy(true);
    setMessage('');
    try {
      const error = await onUploadAttachment({ field_visit_id: visit.id, image_data: imageData });
      if (error) {
        setMessage(error);
      } else {
        await loadAttachments();
        setMessage('Foto anexada à visita.');
      }
    } catch (error) {
      setMessage(formatHttpError(error, 'Falha ao anexar foto.'));
    } finally {
      setBusy(false);
    }
  }, [loadAttachments, onUploadAttachment, pickPhoto, visit.id]);

  const formSections = useMemo(() => templates.map((template) => {
    const schema = template.schema ?? [];
    const answers = formAnswers[template.id] ?? {};

    return (
      <DetailSection key={template.id} title={template.name}>
        <FieldFormRenderer
          schema={schema}
          answers={answers}
          errors={formErrors[template.id]}
          disabled={busy}
          accentColor={accentColor}
          onCapturePhoto={pickPhoto}
          onCaptureSignature={captureSignature}
          onChange={(key, value) => {
            setFormAnswers((prev) => ({
              ...prev,
              [template.id]: { ...prev[template.id], [key]: value },
            }));
            setFormErrors((prev) => {
              const current = prev[template.id];
              if (!current?.[key]) {
                return prev;
              }
              const next = { ...current };
              delete next[key];
              return { ...prev, [template.id]: next };
            });
          }}
        />
        <View style={{ marginTop: spacing.sm }}>
          <Button
            label="Enviar formulário"
            icon={buttonIcons.form}
            onPress={() => submitForm(template)}
            disabled={busy}
            variant="secondary"
            fullWidth
          />
        </View>
      </DetailSection>
    );
  }), [accentColor, busy, captureSignature, formAnswers, formErrors, pickPhoto, submitForm, templates]);

  const clientTitle = visit.client_name ?? visit.service_order?.number ?? 'Visita';
  const visitSubtitle = `${visit.service_order?.number ?? 'O.S.'} · ${visitStatusLabel(visit.status, labels)}`;

  const menuButton = (
    <PressableScale
      onPress={() => setMenuOpen((v) => !v)}
      accessibilityLabel="Menu da visita"
      scaleTo={0.92}
      style={{
        width: 40,
        height: 40,
        borderRadius: 20,
        backgroundColor: colors.surfaceMuted,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <FontAwesome6 name={menuOpen ? 'xmark' : 'ellipsis'} size={16} color={colors.ink} />
    </PressableScale>
  );

  return (
    <>
    <VisitDetailChrome
      title={clientTitle}
      subtitle={visitSubtitle}
      accentColor={palette.accent ?? palette.text}
      onBack={onBack}
      headerTrailing={menuButton}
      statusSlot={<StatusChip status={visit.status} labels={labels} />}
      belowHeader={
        menuOpen ? (
          <View style={{ marginHorizontal: spacing.md, marginBottom: spacing.sm, marginTop: spacing.xs }}>
            <MenuGlassSection>
            {onOpenServiceOrder ? (
              <VisitMenuRow icon={visitMenuIcons.pending} label="Ordem de serviço" onPress={onOpenServiceOrder} />
            ) : null}
            {onOpenPendings ? (
              <VisitMenuRow icon={visitMenuIcons.pending} label="Registrar pendência desta visita" onPress={onOpenPendings} />
            ) : null}
            <VisitMenuRow
              icon={visitMenuIcons.offlineQueue}
              label="Guardar situação sem conexão"
              hint="Segure para confirmar"
              onLongPress={() => primaryStatus && void onQueueTransition(visit.id, primaryStatus)}
            />
            </MenuGlassSection>
          </View>
        ) : null
      }
      scrollPaddingBottom={primaryStatus && hasInAppNav && onNavigateToVisit ? 200 : undefined}
      footer={
        primaryStatus || (hasInAppNav && onNavigateToVisit) ? (
          <PrimaryFooterCTA
            label={primaryStatus ? transitionCtaLabel(primaryStatus, labels) : 'Navegar até o cliente'}
            onPress={() => (primaryStatus ? beginTransition(primaryStatus) : onNavigateToVisit?.())}
            loading={busy}
            disabled={busy}
            variant={primaryStatus ? transitionButtonVariant(primaryStatus) : 'secondary'}
            secondaryLabel={
              primaryStatus && hasInAppNav && onNavigateToVisit ? 'Navegar até o cliente' : undefined
            }
            secondaryOnPress={primaryStatus && hasInAppNav && onNavigateToVisit ? onNavigateToVisit : undefined}
            secondaryVariant={visit.status === 'en_route' ? 'warning' : 'secondary'}
            icon={
              primaryStatus
                ? transitionButtonIcon(primaryStatus)
                : buttonIcons.navigate
            }
            secondaryIcon={primaryStatus && hasInAppNav && onNavigateToVisit ? buttonIcons.navigate : undefined}
          />
        ) : null
      }
    >
        {showAgendaOrderHint ? (
          <GlassListCard style={{ marginBottom: spacing.md, borderLeftWidth: 4, borderLeftColor: colors.warning, backgroundColor: '#FFFBEB' }}>
            <Text style={{ ...typography.subtitle, color: '#92400E' }}>Não é a próxima visita do dia</Text>
            <Text style={{ ...typography.caption, marginTop: 4, color: '#B45309' }}>
              Avance as visitas anteriores antes de iniciar deslocamento ou atendimento.
            </Text>
          </GlassListCard>
        ) : null}

        <DetailSection title="Quando e onde">
          <Text style={{ ...typography.timeHero }}>{formatScheduled(visit.scheduled_at)}</Text>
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
          <Text style={{ ...typography.body, marginTop: spacing.xs, lineHeight: 24 }}>{formatAddress(visit.address)}</Text>
          {openMaps ? (
            <View style={{ marginTop: spacing.sm, gap: spacing.xs }}>
              <Button
                label="Abrir no mapa"
                variant="secondary"
                icon={buttonIcons.map}
                onPress={() => Linking.openURL(openMaps)}
              />
              <Button label="Compartilhar local" variant="ghost" icon={buttonIcons.share} onPress={() => void shareLocation()} />
            </View>
          ) : null}
          <View style={{ marginTop: spacing.sm, gap: spacing.xs }}>
            <Button
              label="Link de acompanhamento para o cliente"
              variant="secondary"
              icon={buttonIcons.share}
              onPress={() => void shareTracking()}
              disabled={busy}
            />
            {canShareEnRoute ? (
              <Button
                label="Avisar o cliente"
                variant="secondary"
                icon={buttonIcons.send}
                onPress={() => {
                  setNoticeReceipt(null);
                  setNoticeOpen(true);
                }}
                disabled={busy}
              />
            ) : null}
          </View>
        </DetailSection>

        {transitions.length > 1 ? (
          <View>
            <SectionHeader title="Outras ações" />
            {busy ? <ActivityIndicator style={{ marginBottom: spacing.sm }} /> : null}
            <View style={{ gap: spacing.sm }}>
              {transitions.slice(1).map((status) => (
                <PressableScale
                  key={status}
                  onPress={() => beginTransition(status)}
                  disabled={busy}
                  scaleTo={0.98}
                  style={{
                    backgroundColor: transitionChipBackground(status),
                    paddingHorizontal: 16,
                    paddingVertical: 12,
                    borderRadius: radius.lg,
                    minHeight: 48,
                    justifyContent: 'center',
                  }}
                >
                  <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 }}>
                    <FontAwesome6
                      name={transitionButtonIcon(status) as never}
                      size={14}
                      color={transitionChipTextColor(status)}
                    />
                    <Text style={{ color: transitionChipTextColor(status), fontWeight: '600' }}>
                      {transitionCtaLabel(status, labels)}
                    </Text>
                  </View>
                </PressableScale>
              ))}
            </View>
          </View>
        ) : null}

        <DetailSection title="Assinatura do cliente">
          {signed ? (
            <>
              <Text style={{ ...typography.label, color: colors.success }}>
                Registrada em {formatScheduled(visit.signed_at ?? undefined)}
              </Text>
              {visit.customer_signature?.startsWith('data:') ? (
                <Image
                  source={{ uri: visit.customer_signature }}
                  style={{
                    marginTop: spacing.sm,
                    width: '100%',
                    height: 120,
                    borderRadius: radius.md,
                    backgroundColor: colors.surfaceMuted,
                  }}
                  resizeMode="contain"
                />
              ) : null}
            </>
          ) : (
            <Button
              label="Coletar assinatura do cliente"
              icon={buttonIcons.signature}
              onPress={() => void signVisit()}
              disabled={busy}
              loading={busy}
              variant="secondary"
              fullWidth
            />
          )}
          {signatureNote ? (
            <Text
              style={{
                ...typography.body,
                marginTop: spacing.sm,
                color: signatureNote === 'Assinatura registrada.' ? colors.success : colors.danger,
              }}
            >
              {signatureNote}
            </Text>
          ) : null}
        </DetailSection>

        {visitExpenses.length > 0 || onOpenExpenses ? (
          <DetailSection
            title="Despesas"
            trailing={
              onOpenExpenses && visitExpenses.length > 0 ? (
                <Pressable onPress={onOpenExpenses} disabled={busy} hitSlop={8}>
                  <Text style={{ ...typography.caption, fontWeight: '600', color: colors.ink }}>+ Nova</Text>
                </Pressable>
              ) : undefined
            }
          >
            {visitExpenses.length === 0 ? (
              <Text style={{ ...typography.body, color: colors.textSecondary }}>Nenhuma despesa nesta visita.</Text>
            ) : (
              visitExpenses.map((row, index) => (
                <View
                  key={row.id}
                  style={{
                    paddingVertical: spacing.sm,
                    borderTopWidth: index === 0 ? 0 : 1,
                    borderTopColor: colors.surfaceMuted,
                  }}
                >
                  <Text style={typography.subtitle}>{formatBrl(row.amount)}</Text>
                  {row.description ? <Text style={{ ...typography.caption, marginTop: 2 }}>{row.description}</Text> : null}
                  <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>
                    {row.status ? fieldExpenseStatusLabel(row.status) : '—'}
                    {row.has_receipt ? ' · com comprovante' : ''}
                  </Text>
                </View>
              ))
            )}
            {onOpenExpenses && visitExpenses.length === 0 ? (
              <View style={{ marginTop: spacing.sm }}>
                <Button
                  label="Lançar despesa"
                  variant="secondary"
                  icon={buttonIcons.expense}
                  onPress={onOpenExpenses}
                  disabled={busy}
                  fullWidth
                />
              </View>
            ) : null}
          </DetailSection>
        ) : null}

        <DetailSection title="Evidências · fotos">
          <Button
            label="Anexar foto"
            icon={buttonIcons.photo}
            onPress={() => void uploadVisitAttachment()}
            disabled={busy}
            variant="secondary"
            fullWidth
          />
          {attachments.length > 0 ? (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginTop: spacing.md }}>
              {attachments.map((row) => (
                <View key={row.id} style={{ marginRight: spacing.sm, width: 128 }}>
                  <Image
                    source={{ uri: row.image_data }}
                    style={{
                      width: 128,
                      height: 128,
                      borderRadius: radius.lg,
                      backgroundColor: colors.surfaceMuted,
                    }}
                    accessibilityLabel={row.caption ?? 'Foto da visita'}
                  />
                  {row.caption ? (
                    <Text style={{ ...typography.caption, marginTop: 4 }} numberOfLines={2}>
                      {row.caption}
                    </Text>
                  ) : null}
                </View>
              ))}
            </ScrollView>
          ) : (
            <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.textMuted }}>
              Nenhuma foto anexada ainda.
            </Text>
          )}
        </DetailSection>

        {completionChecklist.length > 0 ? (
          <DetailSection title="Checklist de conclusão">
            {completionChecklist.map((item, index) => (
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

        {templates.length > 0 ? (
          <>
            <SectionHeader title="Formulários" />
            {formSections}
          </>
        ) : null}

        {message ? <Text style={{ ...typography.body, marginTop: spacing.md, color: colors.textSecondary }}>{message}</Text> : null}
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
      accentColor={accentColor}
      completionChecklist={completionChecklist}
      onDismiss={() => setTransitionSheet(null)}
      onConfirmImpeded={confirmImpeded}
      onConfirmCompleted={() => {
        if (transitionSheet?.status) {
          void executeTransition(transitionSheet.status);
        }
      }}
    />

    <SignatureCaptureModal
      visible={signatureModalVisible}
      onDismiss={() => {
        signatureResolver.current?.(null);
        signatureResolver.current = null;
        setSignatureModalVisible(false);
      }}
      onConfirm={(dataUrl: string) => {
        signatureResolver.current?.(dataUrl);
        signatureResolver.current = null;
        setSignatureModalVisible(false);
      }}
    />

    <SuccessMomentOverlay visible={successMoment.visible} accentColor={accentColor} />
  </>
  );
}
