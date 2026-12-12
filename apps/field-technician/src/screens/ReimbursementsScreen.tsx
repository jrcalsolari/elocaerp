import { useEffect, useState } from 'react';
import { ActivityIndicator, ScrollView, Text } from 'react-native';
import type { AxiosInstance } from 'axios';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { formatRecordDate } from '../../../field-shared/recordDetailFormat';
import { typography } from '../../../field-shared/theme/tokens';

type Row = {
  id: string;
  amount: number;
  description?: string | null;
  status?: string;
  created_at?: string;
};

type Props = {
  client: AxiosInstance;
  onBack: () => void;
};

export function ReimbursementsScreen({ client, onBack }: Props) {
  const [rows, setRows] = useState<Row[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    void (async () => {
      try {
        const { data } = await client.get<{ data: Row[] }>('/field/mobile/reimbursements');
        setRows(data.data ?? []);
      } finally {
        setLoading(false);
      }
    })();
  }, [client]);

  return (
    <FieldStackScaffold title="Reembolsos" onBack={onBack}>
      {loading ? (
        <ActivityIndicator />
      ) : rows.length === 0 ? (
        <Text style={typography.bodyMuted}>Nenhum reembolso. Lance despesa com tipo reimbursement na fila sync.</Text>
      ) : (
        <ScrollView>
          {rows.map((r) => (
            <GlassListCard key={r.id}>
              <Text style={typography.subtitle}>
                {Number(r.amount).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
              </Text>
              <Text style={typography.caption}>
                {[r.description, r.status, r.created_at ? formatRecordDate(r.created_at) : null].filter(Boolean).join(' · ')}
              </Text>
            </GlassListCard>
          ))}
        </ScrollView>
      )}
    </FieldStackScaffold>
  );
}
