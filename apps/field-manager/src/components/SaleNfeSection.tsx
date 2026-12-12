import { FontAwesome6 } from '@expo/vector-icons';
import { useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { colors, formatRecordDate, spacing, typography } from '../../../field-shared';
import { DetailFactGrid, type DetailFact } from '../../../field-shared/components/DetailFactGrid';
import { DetailSection } from '../../../field-shared/components/DetailSection';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { StatusChip } from '../../../field-shared/components/StatusChip';
import { useManagerSession } from '../context/ManagerSessionContext';
import { openSaleNfeDanfe } from '../utils/openSaleNfeDanfe';

export type SaleNfePayload = {
  can_danfe?: boolean;
  is_authorized?: boolean;
  is_preview?: boolean;
  fiscal_document_id?: string | null;
  number?: string | null;
  series?: string | null;
  access_key?: string | null;
  status_label?: string | null;
  status_tone?: string | null;
  authorized_at?: string | null;
};

type Props = {
  saleId: string;
  saleNumber?: string;
  saleNfe: SaleNfePayload | null | undefined;
};

export function SaleNfeSection({ saleId, saleNumber, saleNfe }: Props) {
  const { auth } = useManagerSession();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  if (!saleNfe?.can_danfe) {
    return null;
  }

  const facts: DetailFact[] = [
    {
      label: 'Número NF-e',
      value: saleNfe.number ? `${saleNfe.number}${saleNfe.series ? ` / série ${saleNfe.series}` : ''}` : '—',
      icon: 'hashtag',
    },
    {
      label: 'Chave de acesso',
      value: saleNfe.access_key ? String(saleNfe.access_key) : '—',
      icon: 'key',
    },
    {
      label: 'Autorização',
      value: formatRecordDate(saleNfe.authorized_at, { withTime: true }),
      icon: 'calendar-check',
    },
  ];

  const openDanfe = () => {
    if (!auth?.token) {
      setError('Sessão expirada. Entre novamente.');
      return;
    }
    setError('');
    setLoading(true);
    void openSaleNfeDanfe({
      token: auth.token,
      saleId,
      onError: (message) => setError(message),
    }).finally(() => setLoading(false));
  };

  const danfeLabel = saleNfe.is_authorized ? 'Ver DANFE' : 'Ver pré-DANFE';
  const danfeHint = saleNfe.is_preview
    ? 'Documento auxiliar sem valor fiscal até autorização na SEFAZ.'
    : 'PDF gerado a partir da NF-e autorizada.';

  return (
    <DetailSection title="NF-e de venda">
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: spacing.sm, gap: spacing.sm }}>
        <View style={{ flex: 1 }}>
          <Text style={{ ...typography.subtitle }}>{saleNumber ? `Venda ${saleNumber}` : 'Nota fiscal'}</Text>
          {saleNfe.status_label ? (
            <View style={{ marginTop: spacing.xs, alignSelf: 'flex-start' }}>
              <StatusChip label={String(saleNfe.status_label)} tone={saleNfe.status_tone ?? undefined} />
            </View>
          ) : saleNfe.is_preview ? (
            <Text style={{ ...typography.caption, color: colors.warning, marginTop: 4 }}>Pré-visualização (não autorizada)</Text>
          ) : null}
        </View>
        <PressableScale
          onPress={openDanfe}
          disabled={loading}
          style={{
            flexDirection: 'row',
            alignItems: 'center',
            gap: 8,
            backgroundColor: colors.primary,
            paddingHorizontal: spacing.md,
            paddingVertical: spacing.sm,
            borderRadius: 12,
            opacity: loading ? 0.7 : 1,
          }}
        >
          {loading ? <ActivityIndicator color="#fff" size="small" /> : <FontAwesome6 name="file-pdf" size={14} color="#fff" />}
          <Text style={{ ...typography.caption, color: '#fff', fontWeight: '700' }}>{danfeLabel}</Text>
        </PressableScale>
      </View>
      <Text style={{ ...typography.caption, color: colors.textSecondary, marginBottom: spacing.sm }}>{danfeHint}</Text>
      <DetailFactGrid facts={facts} columns={1} />
      {error ? <Text style={{ ...typography.body, color: colors.danger, marginTop: spacing.sm }}>{error}</Text> : null}
    </DetailSection>
  );
}
