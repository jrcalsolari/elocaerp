import { useEffect, useState } from 'react';
import type { AxiosInstance } from 'axios';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { Text } from 'react-native';
import { typography } from '../../../field-shared/theme/tokens';

type Row = { id: string; label?: string; model?: string; manufacturer?: string };

type Props = { client: AxiosInstance; onBack: () => void };

export function VehiclesScreen({ client, onBack }: Props) {
  const [rows, setRows] = useState<Row[]>([]);
  const [message, setMessage] = useState('');

  useEffect(() => {
    void (async () => {
      try {
        const { data } = await client.get<{ data: Row[]; message?: string }>('/field/mobile/vehicles');
        setRows(data.data ?? []);
        setMessage(data.message ?? '');
      } catch {
        setMessage('Falha ao carregar frota.');
      }
    })();
  }, [client]);

  return (
    <FieldStackScaffold title="Veículos" onBack={onBack}>
      {message ? <Text style={typography.bodyMuted}>{message}</Text> : null}
      {rows.map((r) => (
        <GlassListCard key={r.id}>
          <Text style={typography.subtitle}>{r.label ?? 'Veículo'}</Text>
          <Text style={typography.caption}>
            {[r.manufacturer ? `Fabricante ${r.manufacturer}` : null, r.model ? `Modelo ${r.model}` : null].filter(Boolean).join(' · ') || 'Frota da empresa'}
          </Text>
        </GlassListCard>
      ))}
    </FieldStackScaffold>
  );
}
