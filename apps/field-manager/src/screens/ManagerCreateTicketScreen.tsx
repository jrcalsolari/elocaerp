import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import { useState } from 'react';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { FormScreenScroll } from '../../../field-shared/components/FormScreenScroll';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { TextField } from '../../../field-shared/components/TextField';
import { formatHttpError, laravelFieldErrors } from '../../../field-shared/httpErrors';
import { colors } from '../../../field-shared/theme/tokens';
import { ManagerBranchPicker } from '../components/ManagerBranchPicker';
import { ManagerLookupPicker, type ManagerLookupOption } from '../components/ManagerLookupPicker';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

export function ManagerCreateTicketScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { searchPartnersList, createCommercialDocument, bootstrap } = useManagerSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const [partner, setPartner] = useState<ManagerLookupOption | null>(null);
  const [branchId, setBranchId] = useState('');
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [busy, setBusy] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const searchPartners = async (q: string) => {
    const rows = await searchPartnersList(q);
    return rows.map((row) => ({ id: row.id, label: row.name, hint: row.document ?? undefined }));
  };

  const clearField = (key: string) => {
    setFieldErrors((current) => {
      if (!current[key]) {
        return current;
      }
      const next = { ...current };
      delete next[key];
      return next;
    });
  };

  const submit = async () => {
    const next: Record<string, string> = {};
    if (!partner) {
      next.partner_id = 'Escolha o cliente na busca.';
    }
    if (!subject.trim()) {
      next.subject = 'Informe o assunto.';
    }
    if (!branchId) {
      next.branch_id = 'Selecione a filial.';
    }
    setFieldErrors(next);
    if (Object.keys(next).length > 0) {
      return;
    }
    setBusy(true);
    try {
      await createCommercialDocument({
        type: 'ticket',
        branch_id: branchId,
        partner_id: partner!.id,
        subject: subject.trim(),
        description: description.trim() || undefined,
      });
      navigation.goBack();
    } catch (err) {
      const mapped = laravelFieldErrors(err);
      setFieldErrors(
        Object.keys(mapped).length > 0 ? mapped : { subject: formatHttpError(err, 'Não foi possível abrir o chamado.') },
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <FieldStackScaffold
      title="Novo chamado"
      subtitle="Abertura de atendimento"
      onBack={() => navigation.goBack()}
      backLabel="Voltar"
      accentColor={primary}
      footer={
        <PrimaryFooterCTA
          label="Abrir chamado"
          onPress={() => void submit()}
          loading={busy}
          disabled={busy}
          accentColor={primary}
          icon="ticket"
        />
      }
    >
      <FormScreenScroll>
        <MenuGlassSection title="Contexto">
          <ManagerBranchPicker value={branchId} onChange={setBranchId} disabled={busy} />
        </MenuGlassSection>
        <MenuGlassSection title="Cliente">
          <ManagerLookupPicker
            label="Cliente"
            placeholder="Nome ou documento"
            value={partner}
            onChange={(option) => {
              setPartner(option);
              clearField('partner_id');
            }}
            onSearch={searchPartners}
            disabled={busy}
            error={fieldErrors.partner_id}
          />
        </MenuGlassSection>
        <MenuGlassSection title="Atendimento">
          <TextField
            label="Assunto"
            value={subject}
            onChangeText={(value) => {
              setSubject(value);
              clearField('subject');
            }}
            editable={!busy}
            error={fieldErrors.subject}
          />
          <TextField
            label="Descrição"
            value={description}
            onChangeText={(value) => {
              setDescription(value);
              clearField('description');
            }}
            multiline
            editable={!busy}
            error={fieldErrors.description}
            placeholder="Detalhe o problema ou solicitação"
          />
        </MenuGlassSection>
      </FormScreenScroll>
    </FieldStackScaffold>
  );
}
