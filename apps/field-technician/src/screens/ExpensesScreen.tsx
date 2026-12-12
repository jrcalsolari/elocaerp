import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RouteProp } from '@react-navigation/native';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Image, Pressable, Text, View } from 'react-native';
import { Button } from '../../../field-shared/components/Button';
import { fieldExpenseStatusLabel, serviceOrderLabel } from '../../../field-shared/fieldStatusCatalog';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { TextField } from '../../../field-shared/components/TextField';
import { VisitPickerChips } from '../../../field-shared/components/VisitPickerChips';
import { formatBrl } from '../../../field-shared/fieldVisitUi';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import { captureVisitPhoto } from '../media/captureVisitPhoto';
import type { MenuStackParamList } from '../navigation/types';

export function ExpensesScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const route = useRoute<RouteProp<MenuStackParamList, 'Expenses'>>();
  const { visits, loadVisits, listExpenses, listVisitExpenses, createExpense, bootstrap, openVisit } = useFieldSession();
  const allowPhotoGallery = bootstrap?.mobile_settings?.allow_photo_gallery !== false;
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const [items, setItems] = useState<
    {
      id: string;
      amount: number;
      description?: string | null;
      status?: string;
      service_order_number?: string | null;
      field_visit_id?: string | null;
      has_receipt?: boolean;
    }[]
  >([]);
  const [receiptPreviewById, setReceiptPreviewById] = useState<Record<string, string>>({});
  const [loadingReceiptId, setLoadingReceiptId] = useState<string | null>(null);
  const [showForm, setShowForm] = useState(false);
  const [amount, setAmount] = useState('');
  const [description, setDescription] = useState('');
  const [receiptPreview, setReceiptPreview] = useState('');
  const [visitId, setVisitId] = useState<string | undefined>();
  const [visitError, setVisitError] = useState('');
  const [amountError, setAmountError] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [linkedVisitLabel, setLinkedVisitLabel] = useState<string | null>(null);

  const totalAmount = useMemo(() => items.reduce((sum, row) => sum + row.amount, 0), [items]);

  const refresh = useCallback(async () => {
    setItems(await listExpenses());
  }, [listExpenses]);

  useEffect(() => {
    void refresh();
    void loadVisits('refresh', { tab: 'scheduled' });
  }, [loadVisits, refresh]);

  useEffect(() => {
    const preset = route.params?.visitId;
    if (!preset) {
      return;
    }
    setVisitId(preset);
    setShowForm(true);
    void openVisit(preset).then((detail) => {
      const number = detail?.data?.service_order?.number;
      setLinkedVisitLabel(number ?? `Visita ${preset.slice(0, 8)}`);
    });
  }, [openVisit, route.params?.visitId]);

  const submit = async () => {
    const parsed = Number(amount.replace(',', '.'));
    setVisitError(visitId ? '' : 'Selecione a visita.');
    setAmountError(Number.isFinite(parsed) && parsed > 0 ? '' : 'Informe um valor maior que zero.');
    if (!visitId || !Number.isFinite(parsed) || parsed <= 0) {
      return;
    }
    setBusy(true);
    setMessage('');
    const error = await createExpense({
      field_visit_id: visitId,
      amount: parsed,
      description: description.trim() || undefined,
      receipt_image: receiptPreview || undefined,
    });
    if (error) {
      setMessage(error);
    } else {
      setShowForm(false);
      setAmount('');
      setDescription('');
      setReceiptPreview('');
      setMessage('Despesa registrada.');
      await refresh();
    }
    setBusy(false);
  };

  const attachReceipt = async () => {
    const imageData = await captureVisitPhoto({ allowGallery: allowPhotoGallery });
    if (imageData) {
      setReceiptPreview(imageData);
    }
  };

  const toggleReceiptPreview = async (item: (typeof items)[number]) => {
    if (receiptPreviewById[item.id]) {
      setReceiptPreviewById((prev) => {
        const next = { ...prev };
        delete next[item.id];
        return next;
      });
      return;
    }
    if (!item.has_receipt || !item.field_visit_id) {
      return;
    }
    setLoadingReceiptId(item.id);
    try {
      const rows = await listVisitExpenses(item.field_visit_id);
      const match = rows.find((row) => row.id === item.id);
      if (match?.receipt_image) {
        setReceiptPreviewById((prev) => ({ ...prev, [item.id]: match.receipt_image! }));
      }
    } finally {
      setLoadingReceiptId(null);
    }
  };

  return (
    <FieldStackScaffold
      title="Despesas"
      subtitle="Lançamentos de campo"
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={primary}
      metrics={[
        { icon: 'receipt', label: 'Lançamentos', value: items.length },
        { icon: 'coins', label: 'Total', value: 0, displayOverride: formatBrl(totalAmount) },
      ]}
      toolbar={
        <Button label={showForm ? 'Cancelar' : 'Nova despesa'} variant="secondary" onPress={() => setShowForm((v) => !v)} fullWidth />
      }
    >
      {showForm ? (
        <View style={{ paddingHorizontal: spacing.md }}>
          <MenuGlassSection title="Nova despesa">
            <Text style={{ ...typography.caption, color: visitError ? colors.danger : colors.textSecondary }}>Visita vinculada</Text>
            {linkedVisitLabel ? <Text style={{ ...typography.subtitle, marginTop: spacing.xs }}>{linkedVisitLabel}</Text> : null}
            <VisitPickerChips visits={visits} selectedId={visitId} onSelect={(id) => { setVisitId(id); setVisitError(''); }} />
            {visitError ? <Text style={{ ...typography.caption, color: colors.danger, marginTop: spacing.xs }}>{visitError}</Text> : null}
            <TextField label="Valor (R$)" value={amount} onChangeText={(value) => { setAmount(value); setAmountError(''); }} error={amountError} keyboardType="decimal-pad" placeholder="0,00" />
            <TextField label="Descrição" value={description} onChangeText={setDescription} placeholder="Opcional" />
            <View style={{ marginTop: spacing.sm, gap: spacing.sm }}>
              <Button
                label={receiptPreview ? 'Comprovante anexado' : 'Anexar comprovante (foto)'}
                variant="secondary"
                onPress={() => void attachReceipt()}
                fullWidth
              />
              <Button label="Enviar despesa" onPress={() => void submit()} loading={busy} disabled={busy} fullWidth />
            </View>
          </MenuGlassSection>
        </View>
      ) : null}

      {message ? (
        <Text
          style={{
            ...typography.caption,
            marginHorizontal: spacing.md,
            marginBottom: spacing.sm,
            color: message.includes('registrada') ? colors.success : colors.danger,
          }}
        >
          {message}
        </Text>
      ) : null}

      <FlatList
        data={items}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, flexGrow: 1, paddingBottom: spacing.xxl }}
        renderItem={({ item, index }) => (
          <FadeInUp delay={index * 28}>
            <GlassListCard>
              <Text style={typography.timeHero}>{formatBrl(item.amount)}</Text>
              {item.description ? <Text style={{ ...typography.body, marginTop: spacing.xs }}>{item.description}</Text> : null}
              <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.textMuted }}>
                {serviceOrderLabel(item.service_order_number)} · {item.status ? fieldExpenseStatusLabel(item.status) : '—'}
              </Text>
              {item.has_receipt ? (
                <View
                  style={{
                    alignSelf: 'flex-start',
                    marginTop: spacing.sm,
                    paddingHorizontal: 10,
                    paddingVertical: 4,
                    borderRadius: radius.pill,
                    backgroundColor: colors.accentSoft,
                  }}
                >
                  <Text style={{ ...typography.caption, fontWeight: '600', color: colors.primary }}>Com comprovante</Text>
                </View>
              ) : null}
              {item.has_receipt ? (
                <Pressable onPress={() => void toggleReceiptPreview(item)} style={{ marginTop: spacing.sm, minHeight: 44, justifyContent: 'center' }}>
                  <Text style={{ color: colors.ink, fontWeight: '600' }}>
                    {loadingReceiptId === item.id
                      ? 'Carregando…'
                      : receiptPreviewById[item.id]
                        ? 'Ocultar comprovante'
                        : 'Ver comprovante'}
                  </Text>
                </Pressable>
              ) : null}
              {receiptPreviewById[item.id] ? (
                <Image
                  source={{ uri: receiptPreviewById[item.id] }}
                  style={{
                    marginTop: spacing.sm,
                    width: '100%',
                    height: 200,
                    borderRadius: radius.md,
                    backgroundColor: colors.surfaceMuted,
                  }}
                  resizeMode="contain"
                  accessibilityLabel="Comprovante da despesa"
                />
              ) : null}
            </GlassListCard>
          </FadeInUp>
        )}
        ListEmptyComponent={
          showForm ? null : (
            <EmptyState title="Sem despesas" message="Lance despesas de campo vinculadas à visita." icon="receipt" />
          )
        }
      />
    </FieldStackScaffold>
  );
}
