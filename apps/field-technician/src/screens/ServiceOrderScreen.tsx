import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, Text, View } from 'react-native';
import { Button } from '../../../field-shared/components/Button';
import { TextField } from '../../../field-shared/components/TextField';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { DetailSection } from '../../../field-shared/components/DetailSection';
import { formatBrl, visitStatusLabel } from '../../../field-shared/fieldVisitUi';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import type { AxiosInstance } from 'axios';
import { CatalogProductField } from '../components/CatalogProductField';
import type { VisitDetailPayload } from '../types/visitDetailPayload';

type OrderLine = {
  id: string;
  product_id: string;
  product_name?: string;
  commercial_intent: string;
  quantity: number;
  unit_price: number;
  total: number;
};

type VisitEquipment = {
  id: string;
  asset_id: string;
  asset_tag?: string | null;
  product_name?: string | null;
  warranty_until?: string | null;
  installed_at?: string | null;
};

type VisitSignature = {
  id: string;
  role: string;
  signer_name?: string | null;
  signed_at?: string;
};

type Props = {
  detail: VisitDetailPayload;
  client: AxiosInstance;
  onBack: () => void;
  queueWrites?: boolean;
  onQueueOrderLine: (payload: Record<string, unknown>) => Promise<void>;
};

const SECTIONS = [
  'Resumo',
  'Produtos',
  'Serviços',
  'Materiais',
  'Equipamentos',
  'Estoque',
  'Garantias',
  'Assinaturas',
] as const;

export function ServiceOrderScreen({ detail, client, onBack, queueWrites, onQueueOrderLine }: Props) {
  const [section, setSection] = useState<(typeof SECTIONS)[number]>('Resumo');
  const [lines, setLines] = useState<OrderLine[]>([]);
  const [equipments, setEquipments] = useState<VisitEquipment[]>([]);
  const [loading, setLoading] = useState(true);
  const [equipLoading, setEquipLoading] = useState(false);
  const [tagLookup, setTagLookup] = useState('');
  const [consumeProductId, setConsumeProductId] = useState('');
  const [consumeQty, setConsumeQty] = useState('1');
  const [addProductId, setAddProductId] = useState('');
  const [addQty, setAddQty] = useState('1');
  const [partProductId, setPartProductId] = useState('');
  const [partSerial, setPartSerial] = useState('');
  const [partWarrantyMonths, setPartWarrantyMonths] = useState('12');
  const [signatures, setSignatures] = useState<VisitSignature[]>([]);
  const [witnessName, setWitnessName] = useState('');
  const [witnessSign, setWitnessSign] = useState('');
  const [tagError, setTagError] = useState('');
  const [addProductError, setAddProductError] = useState('');
  const [addQtyError, setAddQtyError] = useState('');
  const [partProductError, setPartProductError] = useState('');
  const [witnessSignError, setWitnessSignError] = useState('');
  const [consumeProductError, setConsumeProductError] = useState('');
  const [consumeQtyError, setConsumeQtyError] = useState('');

  const visitId = detail.data.id;

  const loadLines = useCallback(async () => {
    setLoading(true);
    try {
      const { data } = await client.get<{ data: OrderLine[] }>(`/field/visits/${visitId}/order-lines`);
      setLines(data.data ?? []);
    } catch {
      setLines([]);
    } finally {
      setLoading(false);
    }
  }, [client, visitId]);

  const loadEquipments = useCallback(async () => {
    setEquipLoading(true);
    try {
      const { data } = await client.get<{ data: VisitEquipment[] }>(`/field/visits/${visitId}/equipments`);
      setEquipments(data.data ?? []);
    } catch {
      setEquipments([]);
    } finally {
      setEquipLoading(false);
    }
  }, [client, visitId]);

  const loadSignatures = useCallback(async () => {
    try {
      const { data } = await client.get<{ data: VisitSignature[] }>(`/field/visits/${visitId}/signatures`);
      setSignatures(data.data ?? []);
    } catch {
      setSignatures([]);
    }
  }, [client, visitId]);

  useEffect(() => {
    void loadLines();
    void loadEquipments();
    void loadSignatures();
  }, [loadLines, loadEquipments, loadSignatures]);

  const installByTag = async () => {
    const tag = tagLookup.trim();
    setTagError(tag ? '' : 'Informe a tag ou o serial.');
    if (!tag) {
      return;
    }
    try {
      const lookup = await client.get<{ data: { id: string; product_name?: string } }>('/field/mobile/equipments/lookup', {
        params: { tag },
      });
      await client.post('/field/mobile/equipments/install', {
        field_visit_id: visitId,
        asset_id: lookup.data.data.id,
      });
      setTagLookup('');
      void loadEquipments();
      Alert.alert('Equipamento vinculado', lookup.data.data.product_name ?? 'O equipamento entrou nesta visita.');
    } catch {
      Alert.alert('Erro', 'Tag não encontrada ou instalação negada.');
    }
  };

  const addMaterialLine = async () => {
    const productId = addProductId.trim();
    const quantity = Number(addQty.replace(',', '.'));
    setAddProductError(productId ? '' : 'Escolha um item do catálogo.');
    setAddQtyError(Number.isFinite(quantity) && quantity > 0 ? '' : 'Informe uma quantidade maior que zero.');
    if (!productId || !Number.isFinite(quantity) || quantity <= 0) {
      return;
    }
    const payload = {
      product_id: productId,
      commercial_intent: 'sale',
      quantity,
      unit_price: 0,
    };
    if (queueWrites) {
      await onQueueOrderLine({ field_visit_id: visitId, ...payload });
      Alert.alert('Sem conexão', 'O material foi guardado e será enviado quando houver conexão.');
      return;
    }
    try {
      await client.post(`/field/visits/${visitId}/order-lines`, payload);
      setAddProductId('');
      void loadLines();
    } catch {
      Alert.alert('Erro', 'Não foi possível adicionar material.');
    }
  };

  const createPartUnit = async () => {
    setPartProductError(partProductId.trim() ? '' : 'Escolha o produto da peça.');
    if (!partProductId.trim()) {
      return;
    }
    try {
      await client.post(`/field/visits/${visitId}/part-units`, {
        product_id: partProductId.trim(),
        serial_number: partSerial.trim() || undefined,
        warranty_months: Number(partWarrantyMonths) || undefined,
      });
      setPartProductId('');
      setPartSerial('');
      void loadEquipments();
      Alert.alert('Peça instalada', 'A peça com número de série foi registrada nesta visita.');
    } catch {
      Alert.alert('Erro', 'Não foi possível registrar a peça.');
    }
  };

  const addWitnessSignature = async () => {
    setWitnessSignError(witnessSign.trim() ? '' : 'Informe a assinatura.');
    if (!witnessSign.trim()) {
      return;
    }
    try {
      await client.post(`/field/visits/${visitId}/signatures`, {
        role: 'witness',
        signer_name: witnessName.trim() || 'Testemunha',
        signature: witnessSign.trim(),
      });
      setWitnessName('');
      setWitnessSign('');
      void loadSignatures();
    } catch {
      Alert.alert('Erro', 'Falha ao salvar assinatura.');
    }
  };

  const consumeBackpack = async () => {
    const productId = consumeProductId.trim();
    const quantity = Number(consumeQty.replace(',', '.'));
    setConsumeProductError(productId ? '' : 'Escolha um item do catálogo.');
    setConsumeQtyError(Number.isFinite(quantity) && quantity > 0 ? '' : 'Informe uma quantidade maior que zero.');
    if (!productId || !Number.isFinite(quantity) || quantity <= 0) {
      return;
    }
    try {
      await client.post('/field/mobile/storage/consume', {
        field_visit_id: visitId,
        product_id: productId,
        quantity,
      });
      Alert.alert('Consumo registrado', 'O item saiu da mochila nesta visita.');
    } catch {
      Alert.alert('Erro', 'Saldo insuficiente ou produto inválido.');
    }
  };

  const renderLines = (intent: 'sale' | 'service') => {
    const filtered = lines.filter((line) => line.commercial_intent === intent);
    return (
      <DetailSection title={intent === 'sale' ? 'Produtos' : 'Serviços'}>
        {loading ? (
          <ActivityIndicator color={colors.ink} />
        ) : filtered.length === 0 ? (
          <Text style={{ ...typography.body, color: colors.textSecondary }}>
            {intent === 'sale' ? 'Nenhum produto nesta ordem.' : 'Nenhum serviço nesta ordem.'}
          </Text>
        ) : (
          filtered.map((line) => (
            <Text key={line.id} style={{ ...typography.body, marginBottom: spacing.xs }}>
              {line.product_name ?? line.product_id} · {line.quantity} × {formatBrl(line.unit_price)}
            </Text>
          ))
        )}
      </DetailSection>
    );
  };

  return (
    <FieldStackScaffold
      title="Ordem de serviço"
      subtitle={detail.data.service_order?.number ?? undefined}
      onBack={onBack}
      toolbar={
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: spacing.xs }}>
          {SECTIONS.map((item) => {
            const selected = section === item;
            return (
              <Pressable
                key={item}
                onPress={() => setSection(item)}
                style={{
                  paddingHorizontal: spacing.md,
                  paddingVertical: spacing.sm,
                  borderRadius: radius.pill,
                  backgroundColor: selected ? colors.ink : colors.surfaceMuted,
                }}
              >
                <Text style={{ ...typography.caption, fontWeight: '700', color: selected ? '#fff' : colors.text }}>
                  {item}
                </Text>
              </Pressable>
            );
          })}
        </ScrollView>
      }
    >
      <ScrollView contentContainerStyle={{ paddingHorizontal: spacing.md, paddingBottom: spacing.xxl }}>
      {section === 'Resumo' && (
        <DetailSection title="Situação">
          <Text style={typography.body}>
            {detail.data.service_order?.number ?? 'Sem número'} · {visitStatusLabel(detail.data.status)}
          </Text>
          {queueWrites ? (
            <Text style={{ color: colors.warning, marginTop: spacing.xs }}>Sem conexão. As alterações serão enviadas depois.</Text>
          ) : null}
        </DetailSection>
      )}

      {section === 'Produtos' && renderLines('sale')}
      {section === 'Serviços' && renderLines('service')}

      {section === 'Materiais' && (
        <DetailSection title="Materiais">
          {loading ? (
            <ActivityIndicator />
          ) : (
            lines
              .filter((l) => l.commercial_intent === 'sale')
              .map((l) => (
                <Text key={l.id} style={typography.body}>
                  {l.product_name ?? l.product_id} · {l.quantity} × {formatBrl(l.unit_price)}
                </Text>
              ))
          )}
          <View style={{ marginTop: spacing.md, gap: spacing.sm }}>
            <CatalogProductField
              client={client}
              error={addProductError}
              onQueryChange={() => setAddProductError('')}
              onSelect={(product) => {
                setAddProductId(product.id);
                setAddProductError('');
              }}
            />
            <TextField label="Quantidade" value={addQty} onChangeText={(value) => { setAddQty(value); setAddQtyError(''); }} error={addQtyError} keyboardType="decimal-pad" />
            <Button label={queueWrites ? 'Guardar material para enviar' : 'Adicionar material'} onPress={() => void addMaterialLine()} />
          </View>
        </DetailSection>
      )}

      {section === 'Equipamentos' && (
        <DetailSection title="Equipamentos instalados">
          {equipLoading ? <ActivityIndicator /> : null}
          {equipments.length === 0 ? (
            <Text style={{ ...typography.body, color: colors.textSecondary }}>Nenhum equipamento instalado nesta visita.</Text>
          ) : (
            equipments.map((e) => (
              <Text key={e.id} style={{ ...typography.body, marginBottom: spacing.xs }}>
                {e.asset_tag ?? e.asset_id} · {e.product_name ?? 'Ativo'}
              </Text>
            ))
          )}
          <View style={{ marginTop: spacing.md, gap: spacing.sm }}>
            <TextField label="Tag ou serial" value={tagLookup} onChangeText={(value) => { setTagLookup(value); setTagError(''); }} error={tagError} placeholder="Número de série ou patrimônio" />
            <Button label="Instalar pela tag ou serial" onPress={() => void installByTag()} />
            <Text style={{ ...typography.caption, marginTop: spacing.sm }}>Nova peça com número de série</Text>
            <CatalogProductField
              client={client}
              label="Produto da peça"
              error={partProductError}
              onQueryChange={() => setPartProductError('')}
              onSelect={(product) => {
                setPartProductId(product.id);
                setPartProductError('');
              }}
            />
            <TextField label="Serial" value={partSerial} onChangeText={setPartSerial} placeholder="Opcional" />
            <TextField label="Garantia (meses)" value={partWarrantyMonths} onChangeText={setPartWarrantyMonths} keyboardType="number-pad" />
            <Button label="Criar e instalar peça" onPress={() => void createPartUnit()} />
          </View>
        </DetailSection>
      )}

      {section === 'Garantias' && (
        <DetailSection title="Garantias dos equipamentos">
          {equipments.length === 0 ? (
            <Text style={{ ...typography.body, color: colors.textSecondary }}>Nenhuma garantia registrada.</Text>
          ) : (
            equipments.map((e) => (
              <Text key={e.id} style={{ ...typography.body, marginBottom: spacing.xs }}>
                {e.product_name ?? e.asset_tag} · garantia até {e.warranty_until ?? '—'}
              </Text>
            ))
          )}
        </DetailSection>
      )}

      {section === 'Assinaturas' && (
        <DetailSection title="Assinaturas da visita">
          {signatures.length === 0 ? (
            <Text style={{ ...typography.body, color: colors.textSecondary }}>Nenhuma assinatura nesta visita.</Text>
          ) : (
            signatures.map((s) => (
              <Text key={s.id} style={{ ...typography.body, marginBottom: spacing.xs }}>
                {(s.role === 'witness' ? 'Testemunha' : s.role === 'client' ? 'Cliente' : s.role)} · {s.signer_name ?? '—'}
              </Text>
            ))
          )}
          <View style={{ marginTop: spacing.md, gap: spacing.sm }}>
            <TextField label="Nome da testemunha" value={witnessName} onChangeText={setWitnessName} placeholder="Opcional" />
            <TextField label="Assinatura" value={witnessSign} onChangeText={(value) => { setWitnessSign(value); setWitnessSignError(''); }} error={witnessSignError} placeholder="Nome de quem assina" />
            <Button label="Adicionar testemunha" onPress={() => void addWitnessSignature()} />
          </View>
        </DetailSection>
      )}

      {section === 'Estoque' && (
        <DetailSection title="Consumo da mochila">
          <CatalogProductField
            client={client}
            error={consumeProductError}
            onQueryChange={() => setConsumeProductError('')}
            onSelect={(product) => {
              setConsumeProductId(product.id);
              setConsumeProductError('');
            }}
          />
          <TextField label="Quantidade" value={consumeQty} onChangeText={(value) => { setConsumeQty(value); setConsumeQtyError(''); }} error={consumeQtyError} keyboardType="decimal-pad" />
          <Button label="Consumir da mochila" onPress={() => void consumeBackpack()} />
        </DetailSection>
      )}

      </ScrollView>
    </FieldStackScaffold>
  );
}
