import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RouteProp } from '@react-navigation/native';
import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Text, View } from 'react-native';
import { Button, colors, formatHttpError, spacing, todayIsoDate, typography } from '../../../field-shared';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { HorizontalPickerChips } from '../../../field-shared/components/HorizontalPickerChips';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { DateTimeField } from '../../../field-shared/components/DateTimeField';
import { FormScreenScroll } from '../../../field-shared/components/FormScreenScroll';
import { SearchField } from '../../../field-shared/components/SearchField';
import { TextField } from '../../../field-shared/components/TextField';
import { WizardStepPills } from '../../../field-shared/components/WizardStepPills';
import { useFieldHaptics } from '../../../field-shared/hooks/useFieldHaptics';
import { radius } from '../../../field-shared/theme/tokens';
import { useManagerSession, type FieldTechnicianOption } from '../context/ManagerSessionContext';
import type { FieldStackParamList } from '../navigation/types';

type LookupOption = { id: string; name?: string; label?: string; color?: string | null };

const WIZARD_STEPS = [{ label: 'Cliente' }, { label: 'Local' }, { label: 'Agenda' }];

export function CreateVisitScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<FieldStackParamList>>();
  const route = useRoute<RouteProp<FieldStackParamList, 'CreateVisit'>>();
  const haptics = useFieldHaptics();
  const {
    technicians,
    createDispatchVisit,
    searchCustomers,
    loadPartnerAddresses,
    loadActivityTypes,
    loadBranches,
    openVisit,
  } = useManagerSession();
  const accent = colors.primary;

  const defaultDate = route.params?.defaultDate ?? todayIsoDate();
  const [step, setStep] = useState(0);

  const [customerQuery, setCustomerQuery] = useState('');
  const [customers, setCustomers] = useState<LookupOption[]>([]);
  const [partnerId, setPartnerId] = useState<string | null>(null);
  const [partnerLabel, setPartnerLabel] = useState('');
  const [addresses, setAddresses] = useState<LookupOption[]>([]);
  const [partnerAddressId, setPartnerAddressId] = useState<string | undefined>();
  const [branches, setBranches] = useState<LookupOption[]>([]);
  const [branchId, setBranchId] = useState<string | undefined>();
  const [activityTypes, setActivityTypes] = useState<LookupOption[]>([]);
  const [activityTypeId, setActivityTypeId] = useState<string | undefined>();
  const [technicianId, setTechnicianId] = useState<string | undefined>();
  const [scheduleDate, setScheduleDate] = useState(defaultDate);
  const [scheduleTime, setScheduleTime] = useState('09:00');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [searchingCustomers, setSearchingCustomers] = useState(false);

  useEffect(() => {
    void (async () => {
      setBranches(await loadBranches());
      setActivityTypes(await loadActivityTypes());
    })();
  }, [loadActivityTypes, loadBranches]);

  useEffect(() => {
    const q = customerQuery.trim();
    if (q.length < 2) {
      setCustomers([]);
      return;
    }
    const timer = setTimeout(async () => {
      setSearchingCustomers(true);
      try {
        setCustomers(await searchCustomers(q));
      } finally {
        setSearchingCustomers(false);
      }
    }, 350);
    return () => clearTimeout(timer);
  }, [customerQuery, searchCustomers]);

  const selectCustomer = useCallback(async (item: LookupOption) => {
    setPartnerId(item.id);
    setPartnerLabel(item.name ?? '');
    setCustomerQuery(item.name ?? '');
    setCustomers([]);
    setAddresses(await loadPartnerAddresses(item.id));
    setPartnerAddressId(undefined);
    void haptics.success();
  }, [haptics, loadPartnerAddresses]);

  const goNext = () => {
    if (step === 0 && !partnerId) {
      setMessage('Selecione um cliente.');
      return;
    }
    if (step === 1 && !partnerAddressId) {
      setMessage('Selecione o endereço do atendimento.');
      return;
    }
    setMessage('');
    void haptics.lightImpact();
    setStep((s) => Math.min(s + 1, WIZARD_STEPS.length - 1));
  };

  const goBack = () => {
    if (step === 0) {
      navigation.goBack();
      return;
    }
    setMessage('');
    void haptics.selection();
    setStep((s) => Math.max(s - 1, 0));
  };

  const submit = async () => {
    if (!partnerId || !partnerAddressId || !technicianId) {
      setMessage('Selecione cliente, endereço e colaborador.');
      return;
    }
    setBusy(true);
    setMessage('');
    const scheduled_at = `${scheduleDate.trim()}T${scheduleTime.trim()}:00`;
    const result = await createDispatchVisit({
      partner_id: partnerId,
      partner_address_id: partnerAddressId,
      responsible_technician_id: technicianId,
      scheduled_at,
      branch_id: branchId,
      field_activity_type_id: activityTypeId,
      notes: notes.trim() || undefined,
    });
    if (typeof result === 'string') {
      setMessage(result);
      setBusy(false);
      return;
    }
    void haptics.success();
    const detail = await openVisit(result.visitId);
    setBusy(false);
    if (detail) {
      navigation.replace('VisitDetail', { initial: detail });
    } else {
      navigation.goBack();
    }
  };

  const footerLabel = step < WIZARD_STEPS.length - 1 ? 'Continuar' : 'Criar O.S. e visita';
  const footerAction = step < WIZARD_STEPS.length - 1 ? goNext : () => void submit();

  return (
    <FieldStackScaffold
      title="Nova visita"
      subtitle="Despacho de campo"
      onBack={goBack}
      backLabel={step === 0 ? 'Despacho' : 'Voltar'}
      accentColor={accent}
      metrics={[
        {
          icon: 'list-ol',
          label: 'Progresso',
          value: step + 1,
          displayOverride: `${step + 1} / ${WIZARD_STEPS.length}`,
        },
        {
          icon: 'user-check',
          label: 'Cliente',
          value: 0,
          displayOverride: partnerId ? 'OK' : '—',
        },
      ]}
      footer={<PrimaryFooterCTA label={footerLabel} onPress={footerAction} loading={busy} disabled={busy} />}
    >
      <FormScreenScroll>
        <WizardStepPills steps={WIZARD_STEPS} currentIndex={step} accentColor={accent} />

        {step === 0 ? (
          <FadeInUp key="step-client">
            <MenuGlassSection title="Quem será atendido?">
              <Text style={{ ...typography.caption, marginBottom: spacing.xs, color: colors.textSecondary }}>Cliente</Text>
              <SearchField
                value={customerQuery}
                onChangeText={(text) => {
                  setCustomerQuery(text);
                  if (partnerId && text !== partnerLabel) {
                    setPartnerId(null);
                    setPartnerLabel('');
                    setAddresses([]);
                    setPartnerAddressId(undefined);
                  }
                }}
                placeholder="Nome ou documento — mín. 2 letras"
              />
              {searchingCustomers ? <ActivityIndicator style={{ marginTop: spacing.sm }} color={colors.ink} /> : null}
              {customers.length > 0 ? (
                <FlatList
                  data={customers}
                  keyExtractor={(item) => item.id}
                  scrollEnabled={false}
                  style={{ marginTop: spacing.xs, borderRadius: radius.md, overflow: 'hidden', backgroundColor: colors.surfaceMuted }}
                  renderItem={({ item, index }) => (
                    <FadeInUp delay={index * 20} disabled={index > 8}>
                      <PressableScale
                        onPress={() => void selectCustomer(item)}
                        style={{ padding: spacing.sm, borderBottomWidth: 1, borderBottomColor: colors.borderSubtle, minHeight: 48 }}
                      >
                        <Text style={typography.body}>{item.name}</Text>
                      </PressableScale>
                    </FadeInUp>
                  )}
                />
              ) : null}
              {partnerId ? (
                <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.success }}>Cliente: {partnerLabel}</Text>
              ) : null}
            </MenuGlassSection>
          </FadeInUp>
        ) : null}

        {step === 1 ? (
          <FadeInUp key="step-location">
            <MenuGlassSection title="Onde e como">
              {addresses.length > 0 ? (
                <>
                  <Text style={{ ...typography.caption, color: colors.textMuted, textTransform: 'uppercase', letterSpacing: 0.8 }}>
                    Endereço *
                  </Text>
                  <HorizontalPickerChips
                    items={addresses.map((a) => ({ id: a.id, label: a.label ?? '—' }))}
                    selectedId={partnerAddressId}
                    onSelect={setPartnerAddressId}
                  />
                </>
              ) : (
                <Text style={{ ...typography.body, color: colors.textSecondary }}>Nenhum endereço cadastrado para este cliente.</Text>
              )}
              {branches.length > 1 ? (
                <>
                  <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: spacing.md, textTransform: 'uppercase', letterSpacing: 0.8 }}>
                    Filial
                  </Text>
                  <HorizontalPickerChips
                    items={branches.map((b) => ({ id: b.id, label: b.name ?? b.label ?? '—' }))}
                    selectedId={branchId}
                    onSelect={setBranchId}
                  />
                </>
              ) : null}
              {activityTypes.length > 0 ? (
                <>
                  <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: spacing.md, textTransform: 'uppercase', letterSpacing: 0.8 }}>
                    Tipo de atividade
                  </Text>
                  <HorizontalPickerChips
                    items={activityTypes.map((a) => ({ id: a.id, label: a.name ?? a.label ?? '—', color: a.color }))}
                    selectedId={activityTypeId}
                    onSelect={setActivityTypeId}
                  />
                </>
              ) : null}
            </MenuGlassSection>
          </FadeInUp>
        ) : null}

        {step === 2 ? (
          <FadeInUp key="step-schedule">
            <MenuGlassSection title="Quando e quem executa">
              <View style={{ flexDirection: 'row', gap: spacing.sm }}>
                <View style={{ flex: 1 }}>
                  <DateTimeField label="Data *" mode="date" value={scheduleDate} onChange={setScheduleDate} />
                </View>
                <View style={{ width: 150 }}>
                  <DateTimeField label="Hora *" mode="time" value={scheduleTime} onChange={setScheduleTime} />
                </View>
              </View>
              <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: spacing.md, textTransform: 'uppercase', letterSpacing: 0.8 }}>
                Colaborador *
              </Text>
              <HorizontalPickerChips
                items={technicians.map((tech: FieldTechnicianOption) => ({ id: tech.id, label: tech.name }))}
                selectedId={technicianId}
                onSelect={setTechnicianId}
              />
              <TextField
                label="Observações"
                value={notes}
                onChangeText={setNotes}
                multiline
                placeholder="Instruções para o técnico"
                style={{ minHeight: 88, textAlignVertical: 'top', marginTop: spacing.md }}
              />
            </MenuGlassSection>
          </FadeInUp>
        ) : null}

        {message ? <Text style={{ ...typography.body, marginTop: spacing.md, color: colors.danger }}>{message}</Text> : null}

        {step > 0 ? (
          <View style={{ marginTop: spacing.md }}>
            <Button label="Etapa anterior" variant="ghost" onPress={goBack} fullWidth />
          </View>
        ) : null}
      </FormScreenScroll>
    </FieldStackScaffold>
  );
}
