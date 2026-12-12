import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import { useState } from 'react';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { FormScreenScroll } from '../../../field-shared/components/FormScreenScroll';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { TextField } from '../../../field-shared/components/TextField';
import { formatHttpError, laravelFieldErrors } from '../../../field-shared/httpErrors';
import { colors } from '../../../field-shared/theme/tokens';
import { ManagerBranchPicker } from '../components/ManagerBranchPicker';
import { ManagerLookupPicker, type ManagerLookupOption } from '../components/ManagerLookupPicker';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

export function ManagerCreateSimpleCommercialScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'CreateSimpleCommercial'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { searchPartnersList, lookupProducts, createCommercialDocument, bootstrap } = useManagerSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const docType = route.params.type;

  const [partner, setPartner] = useState<ManagerLookupOption | null>(null);
  const [product, setProduct] = useState<ManagerLookupOption | null>(null);
  const [quantity, setQuantity] = useState('1');
  const [branchId, setBranchId] = useState('');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const searchPartners = async (q: string) => {
    const rows = await searchPartnersList(q);
    return rows.map((row) => ({ id: row.id, label: row.name, hint: row.document ?? undefined }));
  };

  const searchProducts = async (q: string) => {
    const rows = await lookupProducts(q);
    return rows.map((row) => ({
      id: row.id,
      label: row.name,
      hint: row.sku ?? undefined,
    }));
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
    if (!partner) {
      next.partner_id = 'Escolha o cliente na busca.';
    }
    if (!product) {
      next.product = 'Escolha um produto do catálogo.';
    }
    if (!Number.isFinite(qty) || qty <= 0) {
      next.quantity = 'Informe uma quantidade maior que zero.';
    }
    setFieldErrors(next);
    if (Object.keys(next).length > 0) {
      return;
    }
    setBusy(true);
    try {
      await createCommercialDocument({
        type: docType,
        partner_id: partner!.id,
        branch_id: branchId || undefined,
        notes: notes.trim() || undefined,
        items: [
          {
            product_id: product!.id,
            quantity: qty,
          },
        ],
      });
      navigation.goBack();
    } catch (err) {
      const mapped = laravelFieldErrors(err);
      setFieldErrors(
        Object.keys(mapped).length > 0 ? mapped : { partner_id: formatHttpError(err, 'Não foi possível salvar.') },
      );
    } finally {
      setBusy(false);
    }
  };

  const footerIcon = docType === 'rental' ? 'truck-ramp-box' : 'cart-shopping';

  return (
    <FieldStackScaffold
      title={route.params.title}
      subtitle={docType === 'rental' ? 'Contrato simplificado' : 'Pedido simplificado'}
      onBack={() => navigation.goBack()}
      backLabel="Voltar"
      accentColor={primary}
      footer={
        <PrimaryFooterCTA
          label="Salvar"
          onPress={() => void submit()}
          loading={busy}
          disabled={busy}
          accentColor={primary}
          icon={footerIcon}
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
            error={fieldErrors.partner_id}
          />
        </MenuGlassSection>
        <MenuGlassSection title="Itens">
          <ManagerLookupPicker
            label="Produto"
            placeholder="Produto, nome ou SKU"
            value={product}
            onChange={(option) => {
              setProduct(option);
              clearField('product');
            }}
            onSearch={searchProducts}
            disabled={busy}
            error={fieldErrors.product ?? fieldErrors['items.0.product_id']}
          />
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
        </MenuGlassSection>
        <MenuGlassSection title="Observações">
          <TextField label="Notas internas (opcional)" value={notes} onChangeText={setNotes} multiline editable={!busy} />
        </MenuGlassSection>
      </FormScreenScroll>
    </FieldStackScaffold>
  );
}
