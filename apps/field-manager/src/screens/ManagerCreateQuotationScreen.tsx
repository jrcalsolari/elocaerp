import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import { useState } from 'react';
import { View } from 'react-native';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { FormScreenScroll } from '../../../field-shared/components/FormScreenScroll';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { TextField } from '../../../field-shared/components/TextField';
import { formatHttpError, laravelFieldErrors } from '../../../field-shared/httpErrors';
import { colors, spacing } from '../../../field-shared/theme/tokens';
import { ManagerBranchPicker } from '../components/ManagerBranchPicker';
import { ManagerLookupPicker, type ManagerLookupOption } from '../components/ManagerLookupPicker';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

function moneyHint(price: number | null | undefined): string | undefined {
  if (price == null) {
    return undefined;
  }
  return price.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function ManagerCreateQuotationScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { searchPartnersList, lookupProducts, createCommercialDocument, bootstrap } = useManagerSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const [partner, setPartner] = useState<ManagerLookupOption | null>(null);
  const [product, setProduct] = useState<ManagerLookupOption | null>(null);
  const [quantity, setQuantity] = useState('1');
  const [unitPrice, setUnitPrice] = useState('');
  const [notes, setNotes] = useState('');
  const [branchId, setBranchId] = useState('');
  const [busy, setBusy] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const searchPartners = async (q: string) => {
    const rows = await searchPartnersList(q);
    return rows.map((row) => ({
      id: row.id,
      label: row.name,
      hint: row.document ?? undefined,
    }));
  };

  const searchProducts = async (q: string) => {
    const rows = await lookupProducts(q);
    return rows.map((row) => ({
      id: row.id,
      label: row.name,
      hint: [row.sku, moneyHint(row.sale_price)].filter(Boolean).join(' · ') || undefined,
      meta: row.sale_price,
    }));
  };

  const onProductPick = (option: ManagerLookupOption | null) => {
    setProduct(option);
    clearField('product');
    clearField('items.0.product_id');
    const price = typeof option?.meta === 'number' ? option.meta : null;
    if (price != null && !unitPrice.trim()) {
      setUnitPrice(String(price).replace('.', ','));
    }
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
    const qty = Number(quantity.replace(',', '.'));
    const price = unitPrice.trim() === '' ? NaN : Number(unitPrice.replace(',', '.'));
    if (!partner) {
      next.partner_id = 'Escolha o cliente na busca.';
    }
    if (!product) {
      next.product = 'Escolha um produto do catálogo.';
    }
    if (!Number.isFinite(qty) || qty <= 0) {
      next.quantity = 'Informe uma quantidade maior que zero.';
    }
    if (unitPrice.trim() !== '' && (!Number.isFinite(price) || price < 0)) {
      next.unit_price = 'Informe um preço válido.';
    }
    setFieldErrors(next);
    if (Object.keys(next).length > 0) {
      return;
    }
    setBusy(true);
    try {
      await createCommercialDocument({
        type: 'quotation',
        partner_id: partner!.id,
        branch_id: branchId || undefined,
        notes: notes.trim() || undefined,
        items: [
          {
            product_id: product!.id,
            quantity: qty,
            unit_price: unitPrice.trim() ? price : undefined,
          },
        ],
      });
      navigation.goBack();
    } catch (err) {
      const mapped = laravelFieldErrors(err);
      setFieldErrors(
        Object.keys(mapped).length > 0
          ? mapped
          : { partner_id: formatHttpError(err, 'Não foi possível criar o orçamento.') },
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <FieldStackScaffold
      title="Novo orçamento"
      subtitle="Proposta comercial"
      onBack={() => navigation.goBack()}
      backLabel="Voltar"
      accentColor={primary}
      footer={
        <PrimaryFooterCTA
          label="Criar orçamento"
          onPress={() => void submit()}
          loading={busy}
          disabled={busy}
          accentColor={primary}
          icon="file-circle-plus"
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
            error={fieldErrors.partner_id ?? fieldErrors.partner}
          />
        </MenuGlassSection>
        <MenuGlassSection title="Itens">
          <ManagerLookupPicker
            label="Produto ou serviço"
            placeholder="Produto, nome ou SKU"
            value={product}
            onChange={onProductPick}
            onSearch={searchProducts}
            disabled={busy}
            error={fieldErrors.product ?? fieldErrors['items.0.product_id']}
          />
          <View style={{ flexDirection: 'row', gap: spacing.sm }}>
            <View style={{ flex: 1 }}>
              <TextField
                label="Quantidade"
                value={quantity}
                onChangeText={(value) => {
                  setQuantity(value);
                  clearField('quantity');
                }}
                error={fieldErrors.quantity}
                keyboardType="decimal-pad"
                editable={!busy}
              />
            </View>
            <View style={{ flex: 1 }}>
              <TextField
                label="Preço"
                value={unitPrice}
                onChangeText={(value) => {
                  setUnitPrice(value);
                  clearField('unit_price');
                }}
                error={fieldErrors.unit_price}
                keyboardType="decimal-pad"
                placeholder="0,00"
                editable={!busy}
              />
            </View>
          </View>
        </MenuGlassSection>
        <MenuGlassSection title="Observações">
          <TextField label="Notas (opcional)" value={notes} onChangeText={setNotes} multiline editable={!busy} />
        </MenuGlassSection>
      </FormScreenScroll>
    </FieldStackScaffold>
  );
}
