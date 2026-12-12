import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Alert, ScrollView, Text, View } from 'react-native';
import type { AxiosInstance } from 'axios';
import { Button } from '../../../field-shared/components/Button';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { TextField } from '../../../field-shared/components/TextField';
import { spacing, typography } from '../../../field-shared/theme/tokens';
import { CatalogProductField } from '../components/CatalogProductField';

type Props = {
  client: AxiosInstance;
  onBack: () => void;
  visitId?: string;
};

type Row = {
  id: string;
  product_name?: string;
  quantity: number;
  status: string;
  created_at?: string;
};

export function StorageRequestsScreen({ client, onBack, visitId }: Props) {
  const [rows, setRows] = useState<Row[]>([]);
  const [loading, setLoading] = useState(true);
  const [productId, setProductId] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [productError, setProductError] = useState('');
  const [quantityError, setQuantityError] = useState('');

  const refresh = useCallback(async () => {
    setLoading(true);
    try {
      const { data } = await client.get<{ data: Row[] }>('/field/mobile/storage-requests');
      setRows(data.data ?? []);
    } finally {
      setLoading(false);
    }
  }, [client]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const create = async () => {
    const qty = Number(quantity.replace(',', '.'));
    setProductError(productId.trim() ? '' : 'Escolha um item do catálogo.');
    setQuantityError(Number.isFinite(qty) && qty > 0 ? '' : 'Informe uma quantidade maior que zero.');
    if (!productId.trim() || !Number.isFinite(qty) || qty <= 0) {
      return;
    }
    try {
      await client.post('/field/mobile/storage-requests', {
        field_visit_id: visitId,
        product_id: productId.trim(),
        quantity: qty,
      });
      setProductId('');
      void refresh();
    } catch {
      Alert.alert('Erro', 'Não foi possível criar a requisição.');
    }
  };

  const deliver = async (id: string) => {
    try {
      await client.post(`/field/mobile/storage-requests/${id}/deliver`);
      void refresh();
    } catch {
      Alert.alert('Erro', 'Entrega não registrada.');
    }
  };

  return (
    <FieldStackScaffold title="Requisições de estoque" onBack={onBack}>
      <View style={{ padding: spacing.md, gap: spacing.sm }}>
        <CatalogProductField
          client={client}
          error={productError}
          onQueryChange={() => setProductError('')}
          onSelect={(product) => {
            setProductId(product.id);
            setProductError('');
          }}
        />
        <TextField label="Quantidade" value={quantity} onChangeText={(value) => { setQuantity(value); setQuantityError(''); }} error={quantityError} keyboardType="decimal-pad" />
        <Button label="Nova requisição" onPress={() => void create()} />
      </View>
      {loading ? (
        <ActivityIndicator />
      ) : (
        <ScrollView>
          {rows.map((r) => (
            <GlassListCard key={r.id}>
              <Text style={typography.body}>
                {r.product_name ?? 'Produto'} · {r.quantity} · {r.status}
              </Text>
              {r.status === 'pending' ? (
                <Button label="Marcar entregue" onPress={() => void deliver(r.id)} />
              ) : null}
            </GlassListCard>
          ))}
        </ScrollView>
      )}
    </FieldStackScaffold>
  );
}
