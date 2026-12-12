import { useCallback, useEffect, useState } from 'react';
import { Alert, Text, View } from 'react-native';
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

type Movement = { id: string; product_name?: string; quantity: number; notes?: string; created_at?: string };

export function StorageHubScreen({ client, onBack, visitId }: Props) {
  const [movements, setMovements] = useState<Movement[]>([]);
  const [productId, setProductId] = useState('');
  const [productName, setProductName] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [productError, setProductError] = useState('');
  const [quantityError, setQuantityError] = useState('');
  const [loading, setLoading] = useState(true);

  const refresh = useCallback(async () => {
    setLoading(true);
    try {
      const { data } = await client.get<{ data: Movement[] }>('/field/mobile/storage/movements');
      setMovements(data.data ?? []);
    } finally {
      setLoading(false);
    }
  }, [client]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const consume = async () => {
    if (!visitId) {
      Alert.alert('Visita', 'Abra a partir de uma visita para consumir peças.');
      return;
    }
    const qty = Number(quantity.replace(',', '.'));
    setProductError(productId ? '' : 'Escolha um item do catálogo.');
    setQuantityError(Number.isFinite(qty) && qty > 0 ? '' : 'Informe uma quantidade maior que zero.');
    if (!productId || !Number.isFinite(qty) || qty <= 0) {
      return;
    }
    try {
      await client.post('/field/mobile/storage/consume', {
        field_visit_id: visitId,
        product_id: productId.trim(),
        quantity: qty,
      });
      Alert.alert('OK', 'Consumo registrado na mochila.');
      setProductId('');
      setProductName('');
      void refresh();
    } catch {
      Alert.alert('Erro', 'Não foi possível consumir (saldo ou permissão).');
    }
  };

  return (
    <FieldStackScaffold title="Estoque / mochila" subtitle="Paridade FC /storage" onBack={onBack}>
      {visitId ? (
        <View style={{ padding: spacing.md, gap: spacing.sm }}>
          <Text style={typography.caption}>Consumo na visita ativa</Text>
          <CatalogProductField
            client={client}
            error={productError}
            onQueryChange={() => setProductError('')}
            onSelect={(product) => {
              setProductId(product.id);
              setProductName(product.name);
              setProductError('');
            }}
          />
          {productName ? <Text style={typography.caption}>{productName}</Text> : null}
          <TextField label="Quantidade" value={quantity} onChangeText={(value) => { setQuantity(value); setQuantityError(''); }} error={quantityError} keyboardType="decimal-pad" />
          <Button label="Consumir da mochila" onPress={() => void consume()} />
        </View>
      ) : (
        <Text style={{ ...typography.bodyMuted, padding: spacing.md }}>Use o menu Mochila para saldos; consumo exige visita.</Text>
      )}
      {!loading &&
        movements.map((m) => (
          <GlassListCard key={m.id}>
            <Text style={typography.subtitle}>{m.product_name ?? 'Produto'}</Text>
            <Text style={typography.caption}>
              {m.quantity} · {m.created_at ?? ''}
            </Text>
          </GlassListCard>
        ))}
    </FieldStackScaffold>
  );
}
