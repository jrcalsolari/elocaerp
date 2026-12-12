import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import { useEffect, useMemo, useState } from 'react';
import { ScrollView, Text, View } from 'react-native';
import {
  colors,
  DetailEntityCard,
  DetailFactGrid,
  formatHttpError,
  formatRecordDate,
  formatRecordDocument,
  formatRecordMoney,
  RecordDetailHero,
  recordText,
  spacing,
  typography,
} from '../../../field-shared';
import type { DetailFact } from '../../../field-shared/components/DetailFactGrid';
import { DetailSection } from '../../../field-shared/components/DetailSection';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { StackScreenHeader } from '../../../field-shared/components/StackScreenHeader';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

function partnerRoleLabels(partner: Record<string, unknown>): string[] {
  const labels: string[] = [];
  if (partner.is_client) {
    labels.push('Cliente');
  }
  if (partner.is_lead) {
    labels.push('Lead');
  }
  if (partner.is_supplier) {
    labels.push('Fornecedor');
  }
  if (partner.is_carrier) {
    labels.push('Transportadora');
  }
  if (partner.is_representative) {
    labels.push('Representante');
  }
  if (partner.is_employee) {
    labels.push('Colaborador');
  }
  return labels;
}

function formatAddressLines(address: Record<string, unknown>): string[] {
  const line1 = [address.street, address.number, address.complement].filter(Boolean).join(', ');
  const line2 = [address.neighborhood, address.city, address.state].filter(Boolean).join(' · ');
  const cep = address.zip_code ? `CEP ${address.zip_code}` : '';
  return [line1, line2, cep].filter((line) => String(line).trim().length > 0);
}

export function PartnerDetailScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'PartnerDetail'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { loadPartner } = useManagerSession();
  const accent = colors.primary;

  const [partner, setPartner] = useState<Record<string, unknown> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    setLoading(true);
    void loadPartner(route.params.role, route.params.id)
      .then(setPartner)
      .catch((reason) => setError(formatHttpError(reason, 'Não foi possível abrir a ficha.')))
      .finally(() => setLoading(false));
  }, [loadPartner, route.params.id, route.params.role]);

  const contacts = (partner?.contacts as Record<string, unknown>[] | undefined) ?? [];
  const addresses = (partner?.addresses as Record<string, unknown>[] | undefined) ?? [];
  const bankAccounts = (partner?.bank_accounts as Record<string, unknown>[] | undefined) ?? [];

  const identityFacts = useMemo((): DetailFact[] => {
    if (!partner) {
      return [];
    }
    return [
      { label: 'Documento', value: formatRecordDocument(partner.document), icon: 'id-card' },
      { label: 'Razão social', value: recordText(partner.legal_name), icon: 'building' },
      { label: 'Nome fantasia', value: recordText(partner.trade_name), icon: 'store' },
      { label: 'Inscrição estadual', value: recordText(partner.state_registration), icon: 'file-lines' },
      { label: 'Inscrição municipal', value: recordText(partner.municipal_registration), icon: 'file-lines' },
      { label: 'Natureza jurídica', value: recordText(partner.legal_nature_label ?? partner.legal_nature_code), icon: 'scale-balanced' },
      { label: 'Tipo', value: recordText(partner.type_label ?? partner.type), icon: 'tags' },
      { label: 'Cadastro', value: formatRecordDate(partner.created_at), icon: 'calendar' },
    ];
  }, [partner]);

  const contactFacts = useMemo((): DetailFact[] => {
    if (!partner) {
      return [];
    }
    return [
      { label: 'E-mail', value: recordText(partner.email), icon: 'envelope' },
      { label: 'Telefone', value: recordText(partner.phone), icon: 'phone' },
      { label: 'Telefone 2', value: recordText(partner.phone_2), icon: 'phone' },
      { label: 'WhatsApp', value: recordText(partner.whatsapp), icon: 'whatsapp' },
      { label: 'Site', value: recordText(partner.website), icon: 'globe' },
    ];
  }, [partner]);

  const commercialFacts = useMemo((): DetailFact[] => {
    if (!partner) {
      return [];
    }
    return [
      { label: 'Limite de crédito', value: partner.credit_limit != null ? formatRecordMoney(partner.credit_limit) : '—', icon: 'credit-card' },
      { label: 'Simples Nacional', value: partner.is_simples_nacional ? 'Sim' : partner.is_simples_nacional === false ? 'Não' : '—', icon: 'receipt' },
      { label: 'Contribuinte ICMS', value: recordText(partner.icms_taxpayer_type), icon: 'percent' },
    ];
  }, [partner]);

  const roleLabels = partner ? partnerRoleLabels(partner) : [];
  const displayName = recordText(partner?.name, route.params.title ?? 'Parceiro');
  const subtitleParts = [recordText(partner?.trade_name, ''), recordText(partner?.type_label, '')].filter((p) => p && p !== '—');

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader title={route.params.title ?? 'Parceiro'} onBack={() => navigation.goBack()} accent={accent} />
      <ScrollView contentContainerStyle={{ padding: spacing.md, paddingBottom: tabBarContentPaddingBottom }}>
        {loading ? <VisitListSkeleton rows={4} /> : null}
        {error ? <Text style={{ ...typography.body, color: colors.danger }}>{error}</Text> : null}
        {partner ? (
          <>
            <RecordDetailHero
              accentColor={accent}
              icon={partner.document && String(partner.document).replace(/\D/g, '').length > 11 ? 'building' : 'user'}
              eyebrow={roleLabels.length > 0 ? roleLabels.join(' · ') : recordText(partner.type_label, 'Parceiro')}
              title={displayName}
              subtitle={subtitleParts.length > 0 ? subtitleParts.join(' · ') : undefined}
              statusLabel={partner.status_label ? String(partner.status_label) : undefined}
              statusTone={partner.status_tone as string | undefined}
              metrics={[
                { label: 'Documento', value: formatRecordDocument(partner.document) },
                { label: 'Contatos', value: String(contacts.length || '—') },
                { label: 'Endereços', value: String(addresses.length || '—') },
              ]}
            />

            <DetailSection title="Identificação">
              <DetailFactGrid facts={identityFacts} />
            </DetailSection>

            <DetailSection title="Canais de contato">
              <DetailFactGrid facts={contactFacts} />
            </DetailSection>

            {(commercialFacts.some((f) => f.value !== '—') || roleLabels.length > 0) && (
              <DetailSection title="Comercial e fiscal">
                {roleLabels.length > 0 ? (
                  <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginBottom: spacing.sm }}>
                    {roleLabels.map((label) => (
                      <View
                        key={label}
                        style={{
                          backgroundColor: colors.surfaceMuted,
                          paddingHorizontal: 10,
                          paddingVertical: 4,
                          borderRadius: 999,
                        }}
                      >
                        <Text style={{ ...typography.caption, color: colors.textSecondary, fontWeight: '600' }}>{label}</Text>
                      </View>
                    ))}
                  </View>
                ) : null}
                <DetailFactGrid facts={commercialFacts} />
              </DetailSection>
            )}

            {contacts.length > 0 ? (
              <DetailSection title={`Pessoas de contato (${contacts.length})`} padded={false}>
                <View style={{ paddingHorizontal: spacing.md }}>
                  {contacts.map((contact, index) => (
                    <DetailEntityCard
                      key={String(contact.id ?? index)}
                      icon="user-tie"
                      accentColor={accent}
                      title={String(contact.name ?? 'Contato')}
                      badge={contact.is_primary ? 'Principal' : contact.role ? String(contact.role) : undefined}
                      lines={[
                        recordText(contact.email, ''),
                        [contact.phone, contact.whatsapp].filter(Boolean).join(' · '),
                      ].filter((line) => line && line !== '—')}
                    />
                  ))}
                </View>
              </DetailSection>
            ) : null}

            {addresses.length > 0 ? (
              <DetailSection title={`Endereços (${addresses.length})`} padded={false}>
                <View style={{ paddingHorizontal: spacing.md }}>
                  {addresses.map((address, index) => (
                    <DetailEntityCard
                      key={String(address.id ?? index)}
                      icon="location-dot"
                      accentColor={accent}
                      title={String(address.type ?? (address.is_primary ? 'Principal' : 'Endereço'))}
                      badge={address.is_primary ? 'Principal' : undefined}
                      lines={formatAddressLines(address)}
                    />
                  ))}
                </View>
              </DetailSection>
            ) : null}

            {bankAccounts.length > 0 ? (
              <DetailSection title={`Dados bancários (${bankAccounts.length})`} padded={false}>
                <View style={{ paddingHorizontal: spacing.md }}>
                  {bankAccounts.map((account, index) => (
                    <DetailEntityCard
                      key={String(account.id ?? index)}
                      icon="building-columns"
                      accentColor={accent}
                      title={String(account.bank_name ?? account.bank_code ?? 'Conta')}
                      badge={account.is_primary ? 'Principal' : undefined}
                      lines={[
                        [account.agency, account.account_number, account.account_type].filter(Boolean).join(' · '),
                        account.pix_key ? `PIX: ${String(account.pix_key)}` : '',
                      ].filter(Boolean)}
                    />
                  ))}
                </View>
              </DetailSection>
            ) : null}

            {partner.public_notes ? (
              <DetailSection title="Observações">
                <Text style={typography.body}>{String(partner.public_notes)}</Text>
              </DetailSection>
            ) : null}
          </>
        ) : null}
      </ScrollView>
    </ScreenScaffold>
  );
}
