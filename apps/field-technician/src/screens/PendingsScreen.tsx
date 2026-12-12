import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RouteProp } from '@react-navigation/native';
import { useCallback, useEffect, useState } from 'react';
import { FlatList, Text, TextInput, View } from 'react-native';
import { Button } from '../../../field-shared/components/Button';
import { fieldPendingStatusLabel, serviceOrderLabel } from '../../../field-shared/fieldStatusCatalog';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { FieldError, TextField } from '../../../field-shared/components/TextField';
import { VisitPickerChips } from '../../../field-shared/components/VisitPickerChips';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import type { MenuStackParamList } from '../navigation/types';

export function PendingsScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const route = useRoute<RouteProp<MenuStackParamList, 'Pendings'>>();
  const { visits, loadVisits, listPendings, createPending, bootstrap } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const [items, setItems] = useState<
    { id: string; title: string; status?: string; service_order_number?: string | null; visit_sequence?: number }[]
  >([]);
  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [visitId, setVisitId] = useState<string | undefined>();
  const [visitError, setVisitError] = useState('');
  const [titleError, setTitleError] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);

  const refresh = useCallback(async () => {
    setItems(await listPendings());
  }, [listPendings]);

  useEffect(() => {
    void refresh();
    void loadVisits('refresh', { tab: 'scheduled' });
  }, [loadVisits, refresh]);

  useEffect(() => {
    const preset = route.params?.visitId;
    if (preset) {
      setVisitId(preset);
      setShowForm(true);
    }
  }, [route.params?.visitId]);

  const submit = async () => {
    setVisitError(visitId ? '' : 'Selecione a visita.');
    setTitleError(title.trim() ? '' : 'Informe o título.');
    if (!visitId || !title.trim()) {
      return;
    }
    setBusy(true);
    setMessage('');
    const error = await createPending({ field_visit_id: visitId, title: title.trim(), description: description.trim() || undefined });
    if (error) {
      setMessage(error);
    } else {
      setShowForm(false);
      setTitle('');
      setDescription('');
      await refresh();
    }
    setBusy(false);
  };

  return (
    <FieldStackScaffold
      title="Pendências"
      subtitle="Itens em aberto nas visitas"
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={primary}
      metrics={[{ icon: 'clipboard-list', label: 'Em aberto', value: items.length }]}
      toolbar={
        <Button label={showForm ? 'Cancelar formulário' : 'Nova pendência'} variant="secondary" onPress={() => setShowForm((v) => !v)} fullWidth />
      }
    >
      {showForm ? (
        <View style={{ paddingHorizontal: spacing.md }}>
        <MenuGlassSection title="Registrar">
          <Text style={{ ...typography.caption, color: visitError ? colors.danger : colors.textSecondary }}>Visita vinculada</Text>
          <VisitPickerChips visits={visits} selectedId={visitId} onSelect={(id) => { setVisitId(id); setVisitError(''); }} />
          <FieldError message={visitError} />
          <TextField label="Título" value={title} onChangeText={(value) => { setTitle(value); setTitleError(''); }} error={titleError} placeholder="Descreva a pendência" />
          <TextInput
            placeholder="Descrição (opcional)"
            value={description}
            onChangeText={setDescription}
            multiline
            placeholderTextColor={colors.textMuted}
            style={{
              minHeight: 72,
              borderRadius: radius.md,
              paddingHorizontal: spacing.md,
              paddingVertical: spacing.sm,
              backgroundColor: colors.surfaceMuted,
              ...typography.body,
              textAlignVertical: 'top',
              marginTop: spacing.sm,
            }}
          />
          <View style={{ marginTop: spacing.md }}>
            <Button label="Registrar" onPress={submit} loading={busy} disabled={busy} fullWidth />
          </View>
        </MenuGlassSection>
        </View>
      ) : null}

      {message ? <Text style={{ ...typography.caption, marginHorizontal: spacing.md, color: colors.danger }}>{message}</Text> : null}

      <FlatList
        data={items}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, flexGrow: 1 }}
        renderItem={({ item, index }) => (
          <FadeInUp delay={index * 28}>
            <GlassListCard>
              <Text style={typography.title}>{item.title}</Text>
              <Text style={{ ...typography.caption, marginTop: spacing.xs, color: colors.textSecondary }}>
                {serviceOrderLabel(item.service_order_number)} · Visita #{item.visit_sequence ?? '—'}
              </Text>
              {item.status ? (
                <View
                  style={{
                    alignSelf: 'flex-start',
                    marginTop: spacing.sm,
                    paddingHorizontal: 10,
                    paddingVertical: 4,
                    borderRadius: radius.pill,
                    backgroundColor: colors.surfaceMuted,
                  }}
                >
                  <Text style={{ ...typography.caption, fontWeight: '600' }}>
                    {fieldPendingStatusLabel(item.status)}
                  </Text>
                </View>
              ) : null}
            </GlassListCard>
          </FadeInUp>
        )}
        ListEmptyComponent={
          showForm ? null : (
            <EmptyState title="Sem pendências" message="Registre uma pendência vinculada a uma visita." icon="clipboard-list" />
          )
        }
      />
    </FieldStackScaffold>
  );
}
