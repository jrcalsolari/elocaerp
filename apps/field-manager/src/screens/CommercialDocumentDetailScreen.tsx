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
import { SaleNfeSection, type SaleNfePayload } from '../components/SaleNfeSection';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

type PartyRow = {
  role?: string;
  partner?: { name?: string; document?: string | null; email?: string | null };
  partner_id?: string;
};

const PARTY_ROLE_LABELS: Record<string, string> = {
  customer: 'Cliente',
  client: 'Cliente',
  supplier: 'Fornecedor',
  carrier: 'Transportadora',
  billing: 'Cobrança',
  delivery: 'Entrega',
};

function partyLabel(role?: string): string {
  if (!role) {
    return 'Envolvido';
  }
  return PARTY_ROLE_LABELS[role] ?? role.replace(/_/g, ' ');
}

function docIcon(type?: string): 'file-invoice' | 'file-contract' | 'cart-shopping' | 'headset' | 'file-lines' {
  switch (type) {
    case 'rental':
      return 'file-contract';
    case 'sale':
      return 'cart-shopping';
    case 'ticket':
      return 'headset';
    case 'quotation':
      return 'file-invoice';
    default:
      return 'file-lines';
  }
}

export function CommercialDocumentDetailScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'CommercialDocumentDetail'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { loadCommercialDocument } = useManagerSession();
  const accent = colors.primary;

  const [doc, setDoc] = useState<Record<string, unknown> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    setLoading(true);
    void loadCommercialDocument(route.params.id)
      .then(setDoc)
      .catch((reason) => setError(formatHttpError(reason, 'Não foi possível abrir o documento.')))
      .finally(() => setLoading(false));
  }, [loadCommercialDocument, route.params.id]);

  const items = (doc?.items as Record<string, unknown>[] | undefined) ?? [];
  const commitments = (doc?.commitments as Record<string, unknown>[] | undefined) ?? [];
  const parties = (doc?.parties as PartyRow[] | undefined) ?? [];

  const statusLabel = (doc?.status_label as string | undefined) ?? '';
  const statusTone = doc?.status_tone as string | undefined;
  const typeKey = doc?.type ? String(doc.type) : undefined;

  const timelineFacts = useMemo((): DetailFact[] => {
    if (!doc) {
      return [];
    }
    return [
      { label: 'Emissão', value: formatRecordDate(doc.issue_date), icon: 'calendar-day' },
      { label: 'Validade', value: formatRecordDate(doc.valid_until), icon: 'hourglass-half' },
      { label: 'Início', value: formatRecordDate(doc.start_date), icon: 'play' },
      { label: 'Término', value: formatRecordDate(doc.end_date), icon: 'flag-checkered' },
      { label: 'Entrada', value: formatRecordDate(doc.entry_at, { withTime: true }), icon: 'door-open' },
      { label: 'Prazo', value: formatRecordDate(doc.due_at, { withTime: true }), icon: 'clock' },
      { label: 'Prioridade', value: recordText(doc.priority), icon: 'signal' },
      { label: 'Nº processo', value: recordText(doc.public_process_number), icon: 'hashtag' },
    ];
  }, [doc]);

  const valueFacts = useMemo((): DetailFact[] => {
    if (!doc) {
      return [];
    }
    return [
      { label: 'Subtotal', value: formatRecordMoney(doc.subtotal), icon: 'calculator' },
      { label: 'Desconto', value: formatRecordMoney(doc.discount), icon: 'tags' },
      { label: 'Frete', value: formatRecordMoney(doc.freight_amount), icon: 'truck' },
      { label: 'Outros', value: formatRecordMoney(doc.other_amount), icon: 'plus' },
    ];
  }, [doc]);

  const docNumber = recordText(doc?.number, route.params.title ?? 'Documento');
  const typeLabel = recordText(doc?.type_label, 'Documento comercial');

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader title={docNumber} subtitle={doc ? typeLabel : undefined} onBack={() => navigation.goBack()} accent={accent} />
      <ScrollView contentContainerStyle={{ padding: spacing.md, paddingBottom: tabBarContentPaddingBottom }}>
        {loading ? <VisitListSkeleton rows={4} /> : null}
        {error ? <Text style={{ ...typography.body, color: colors.danger }}>{error}</Text> : null}
        {doc ? (
          <>
            <RecordDetailHero
              accentColor={accent}
              icon={docIcon(typeKey)}
              eyebrow={typeLabel}
              title={docNumber}
              subtitle={parties.length > 0 ? `${parties.length} envolvido(s) · ${items.length} item(ns)` : undefined}
              statusLabel={statusLabel || undefined}
              statusTone={statusTone}
              metrics={[
                { label: 'Total', value: formatRecordMoney(doc.total), emphasize: true },
                { label: 'Itens', value: String(items.length) },
                { label: 'Operação', value: commitments.length > 0 ? String(commitments.length) : '—' },
              ]}
            />

            {typeKey === 'sale' ? (
              <SaleNfeSection
                saleId={String(doc.id)}
                saleNumber={docNumber}
                saleNfe={doc.sale_nfe as SaleNfePayload | undefined}
              />
            ) : null}

            <DetailSection title="Datas e prazos">
              <DetailFactGrid facts={timelineFacts} />
            </DetailSection>

            <DetailSection title="Composição de valores">
              <DetailFactGrid facts={valueFacts} />
            </DetailSection>

            {parties.length > 0 ? (
              <DetailSection title={`Envolvidos (${parties.length})`} padded={false}>
                <View style={{ paddingHorizontal: spacing.md }}>
                  {parties.map((party, index) => {
                    const name = party.partner?.name ?? 'Parceiro';
                    return (
                      <DetailEntityCard
                        key={`${party.role ?? 'party'}-${index}`}
                        icon="user"
                        accentColor={accent}
                        title={name}
                        badge={partyLabel(party.role)}
                        lines={[
                          party.partner?.document ? String(party.partner.document) : '',
                          party.partner?.email ? String(party.partner.email) : '',
                        ].filter(Boolean)}
                      />
                    );
                  })}
                </View>
              </DetailSection>
            ) : null}

            {items.length > 0 ? (
              <DetailSection title={`Itens (${items.length})`} padded={false}>
                <View style={{ paddingHorizontal: spacing.md }}>
                  {items.map((item, index) => {
                    const product = item.product as { name?: string; sku?: string | null } | undefined;
                    const description = recordText(item.description ?? product?.name, 'Item');
                    const qty = recordText(item.quantity, '—');
                    const unit = formatRecordMoney(item.unit_price);
                    const lineTotal = formatRecordMoney(item.total ?? item.unit_price);
                    return (
                      <DetailEntityCard
                        key={String(item.id ?? index)}
                        icon="box"
                        accentColor={accent}
                        title={description}
                        badge={product?.sku ? String(product.sku) : undefined}
                        lines={[`Qtd. ${qty} × ${unit}`, `Total ${lineTotal}`]}
                      />
                    );
                  })}
                </View>
              </DetailSection>
            ) : null}

            {commitments.length > 0 ? (
              <DetailSection title="Operação vinculada" padded={false}>
                <View style={{ paddingHorizontal: spacing.md }}>
                  {commitments.map((row, index) => (
                    <DetailEntityCard
                      key={String(row.id ?? index)}
                      icon="truck-ramp-box"
                      accentColor={accent}
                      title={String(row.number ?? row.type ?? 'Compromisso')}
                      badge={row.status_label ? String(row.status_label) : undefined}
                      lines={[recordText(row.status ?? row.commitment_type, '')].filter((line) => line !== '—')}
                    />
                  ))}
                </View>
              </DetailSection>
            ) : null}

            {doc.notes ? (
              <DetailSection title="Observações">
                <Text style={typography.body}>{String(doc.notes)}</Text>
              </DetailSection>
            ) : null}
          </>
        ) : null}
      </ScrollView>
    </ScreenScaffold>
  );
}
