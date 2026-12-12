import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Pressable, Text, View } from 'react-native';
import { Button } from '../../../field-shared/components/Button';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { SearchField } from '../../../field-shared/components/SearchField';
import { FieldError, TextField } from '../../../field-shared/components/TextField';
import { VisitPickerChips } from '../../../field-shared/components/VisitPickerChips';
import { laravelFieldErrors } from '../../../field-shared/httpErrors';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';

type Item = { name: string; sku?: string | null; quantity: number; unit_price: number; total: number };
type Row = {
  id: string;
  number?: string;
  status?: string;
  title?: string | null;
  total?: number;
  customer_name?: string | null;
  items?: Item[];
  created_at?: string;
};
type Product = { id: string; name: string; sku?: string | null; unit?: string | null; sale_price?: number | null };

function money(value?: number): string {
  return (value ?? 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function statusLabel(status?: string): string {
  if (status === 'draft') {
    return 'Rascunho';
  }
  if (status === 'sent') {
    return 'Enviado';
  }
  return status ?? 'Rascunho';
}

export function QuotationsScreen({ onBack }: { onBack: () => void }) {
  const { client, visits, loadVisits, bootstrap } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const [rows, setRows] = useState<Row[]>([]);
  const [loading, setLoading] = useState(true);
  const [showForm, setShowForm] = useState(false);
  const [visitId, setVisitId] = useState<string>();
  const [query, setQuery] = useState('');
  const [products, setProducts] = useState<Product[]>([]);
  const [product, setProduct] = useState<Product | null>(null);
  const [quantity, setQuantity] = useState('1');
  const [unitPrice, setUnitPrice] = useState('');
  const [title, setTitle] = useState('');
  const [email, setEmail] = useState('');
  const [visitError, setVisitError] = useState('');
  const [productError, setProductError] = useState('');
  const [quantityError, setQuantityError] = useState('');
  const [priceError, setPriceError] = useState('');
  const [emailError, setEmailError] = useState('');
  const [sendingId, setSendingId] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');

  const totalAmount = useMemo(() => rows.reduce((sum, row) => sum + (row.total ?? 0), 0), [rows]);

  const reload = useCallback(async () => {
    setLoading(true);
    try {
      const { data } = await client.get<{ data: Row[] }>('/field/mobile/quotations');
      setRows(data.data ?? []);
    } catch {
      setMessage('Não foi possível carregar os orçamentos.');
    } finally {
      setLoading(false);
    }
  }, [client]);

  useEffect(() => {
    void reload();
    void loadVisits('refresh', { tab: 'scheduled' });
  }, [loadVisits, reload]);

  useEffect(() => {
    const term = query.trim();
    if (term.length < 2 || product?.name === term) {
      setProducts([]);
      return;
    }
    const timer = setTimeout(() => {
      void client
        .get<{ data: Product[] }>('/field/mobile/lookups/catalog-products', { params: { q: term } })
        .then(({ data }) => setProducts(data.data ?? []))
        .catch(() => setProducts([]));
    }, 300);
    return () => clearTimeout(timer);
  }, [client, product?.name, query]);

  const pickProduct = (item: Product) => {
    setProduct(item);
    setProductError('');
    setQuery(item.name);
    setProducts([]);
    if (item.sale_price != null) {
      setUnitPrice(String(item.sale_price).replace('.', ','));
    }
  };

  const createQuotation = async () => {
    const qty = Number(quantity.replace(',', '.'));
    const price = unitPrice.trim() === '' ? 0 : Number(unitPrice.replace(',', '.'));
    setVisitError(visitId ? '' : 'Selecione a visita.');
    setProductError(product ? '' : 'Escolha um produto do catálogo.');
    setQuantityError(Number.isFinite(qty) && qty > 0 ? '' : 'Informe uma quantidade maior que zero.');
    setPriceError(Number.isFinite(price) && price >= 0 ? '' : 'Informe um preço válido.');
    if (!visitId || !product || !Number.isFinite(qty) || qty <= 0 || !Number.isFinite(price) || price < 0) {
      return;
    }
    setBusy(true);
    setMessage('');
    try {
      await client.post('/field/mobile/quotations', {
        field_visit_id: visitId,
        product_id: product.id,
        quantity: qty,
        unit_price: price,
        title: title.trim() || undefined,
      });
      setTitle('');
      setQuantity('1');
      setUnitPrice('');
      setProduct(null);
      setQuery('');
      setShowForm(false);
      setMessage('Rascunho criado.');
      await reload();
    } catch (error) {
      const mapped = laravelFieldErrors(error);
      setVisitError(mapped.field_visit_id ?? '');
      setProductError(mapped.product_id ?? '');
      setQuantityError(mapped.quantity ?? '');
      setPriceError(mapped.unit_price ?? '');
      if (!mapped.field_visit_id && !mapped.product_id && !mapped.quantity && !mapped.unit_price) {
        setMessage('Não foi possível criar o orçamento.');
      }
    } finally {
      setBusy(false);
    }
  };

  const sendQuotation = async (id: string) => {
    setBusy(true);
    setMessage('');
    try {
      await client.post(`/field/mobile/quotations/${id}/send`, { email: email.trim() || undefined });
      setSendingId(null);
      setEmail('');
      setMessage('Enviado para o e-mail do cliente.');
    } catch (error) {
      const mapped = laravelFieldErrors(error);
      setEmailError(mapped.email ?? 'Informe o e-mail do cliente ou cadastre-o no parceiro.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <FieldStackScaffold
      title="Orçamentos"
      subtitle="Das suas visitas"
      onBack={onBack}
      backLabel="Menu"
      accentColor={primary}
      metrics={[
        { icon: 'file-invoice', label: 'Rascunhos', value: rows.length },
        { icon: 'coins', label: 'Total', value: 0, displayOverride: money(totalAmount) },
      ]}
      toolbar={
        rows.length > 0 || showForm ? (
          <Button
            label={showForm ? 'Cancelar' : 'Novo orçamento'}
            variant="secondary"
            onPress={() => setShowForm((open) => !open)}
            fullWidth
          />
        ) : null
      }
    >
      <FlatList
        data={loading ? [] : rows}
        keyExtractor={(row) => row.id}
        contentContainerStyle={{ paddingHorizontal: spacing.md, paddingBottom: spacing.xxl, flexGrow: 1 }}
        keyboardShouldPersistTaps="handled"
        ListHeaderComponent={
          <View>
            {showForm ? (
              <MenuGlassSection title="Novo orçamento">
                <Text style={typography.caption}>Visita</Text>
                {visits.length === 0 ? (
                  <Text style={{ ...typography.body, marginTop: spacing.xs, color: visitError ? colors.danger : colors.textSecondary }}>
                    {visitError || 'Nenhuma visita na agenda para vincular.'}
                  </Text>
                ) : (
                  <VisitPickerChips visits={visits} selectedId={visitId} onSelect={(id) => { setVisitId(id); setVisitError(''); }} />
                )}
                <FieldError message={visits.length > 0 ? visitError : undefined} />
                <TextField label="Título" value={title} onChangeText={setTitle} placeholder="Opcional" editable={!busy} />
                <SearchField value={query} onChangeText={(value) => { setQuery(value); setProductError(''); }} placeholder="Produto, nome ou SKU" error={productError} />
                {products.map((item) => (
                  <Pressable key={item.id} onPress={() => pickProduct(item)} style={{ paddingVertical: spacing.sm }}>
                    <Text style={typography.subtitle}>{item.name}</Text>
                    <Text style={{ ...typography.caption, color: colors.textMuted }}>
                      {[item.sku, item.unit, item.sale_price != null ? money(item.sale_price) : null].filter(Boolean).join(' · ')}
                    </Text>
                  </Pressable>
                ))}
                {product ? (
                  <View
                    style={{
                      alignSelf: 'flex-start',
                      marginBottom: spacing.sm,
                      paddingHorizontal: 10,
                      paddingVertical: 4,
                      borderRadius: radius.pill,
                      backgroundColor: colors.accentSoft,
                    }}
                  >
                    <Text style={{ ...typography.caption, fontWeight: '600', color: colors.primary }}>{product.name}</Text>
                  </View>
                ) : null}
                <View style={{ flexDirection: 'row', gap: spacing.sm }}>
                  <View style={{ flex: 1 }}>
                    <TextField label="Quantidade" value={quantity} onChangeText={(value) => { setQuantity(value); setQuantityError(''); }} error={quantityError} keyboardType="decimal-pad" editable={!busy} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <TextField label="Preço" value={unitPrice} onChangeText={(value) => { setUnitPrice(value); setPriceError(''); }} error={priceError} keyboardType="decimal-pad" placeholder="0,00" editable={!busy} />
                  </View>
                </View>
                <Button label="Criar rascunho" onPress={() => void createQuotation()} loading={busy} disabled={busy} fullWidth />
              </MenuGlassSection>
            ) : null}
            {message ? (
              <Text
                style={{
                  ...typography.caption,
                  marginBottom: spacing.sm,
                  color: message.includes('criado') || message.includes('Enviado') ? colors.success : colors.danger,
                }}
              >
                {message}
              </Text>
            ) : null}
          </View>
        }
        ListEmptyComponent={
          loading || showForm ? null : (
            <EmptyState
              title="Nenhum orçamento"
              message="Crie um rascunho a partir de uma visita e de um produto do catálogo."
              icon="file-invoice"
              actionLabel="Novo orçamento"
              onAction={() => setShowForm(true)}
            />
          )
        }
        renderItem={({ item, index }) => (
          <FadeInUp delay={index * 28}>
            <GlassListCard>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm }}>
                <View style={{ flex: 1 }}>
                  <Text style={typography.caption}>{item.number ?? 'Orçamento'}</Text>
                  <Text style={{ ...typography.subtitle, marginTop: 2 }}>{item.title || item.customer_name || 'Sem título'}</Text>
                </View>
                <Text style={typography.timeHero}>{money(item.total)}</Text>
              </View>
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
                <Text style={{ ...typography.caption, fontWeight: '600', color: colors.textSecondary }}>{statusLabel(item.status)}</Text>
              </View>
              {(item.items ?? []).map((line) => (
                <Text key={`${item.id}-${line.name}`} style={{ ...typography.body, marginTop: spacing.xs, color: colors.textSecondary }}>
                  {line.quantity}× {line.name} · {money(line.total)}
                </Text>
              ))}
              <View style={{ marginTop: spacing.sm }}>
                {sendingId === item.id ? (
                  <View style={{ gap: spacing.xs }}>
                    <TextField
                      label="E-mail"
                      value={email}
                      onChangeText={(value) => { setEmail(value); setEmailError(''); }}
                      error={emailError}
                      autoCapitalize="none"
                      keyboardType="email-address"
                      placeholder="Se o cliente não tiver e-mail"
                      editable={!busy}
                    />
                    <Button label="Enviar agora" disabled={busy} onPress={() => void sendQuotation(item.id)} fullWidth />
                  </View>
                ) : (
                  <Button label="Enviar por e-mail" variant="secondary" disabled={busy} onPress={() => setSendingId(item.id)} fullWidth />
                )}
              </View>
            </GlassListCard>
          </FadeInUp>
        )}
      />
    </FieldStackScaffold>
  );
}
