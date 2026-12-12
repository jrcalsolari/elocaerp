import { useEffect, useState } from 'react';
import type { AxiosInstance } from 'axios';
import { Pressable, Text, View } from 'react-native';
import { SearchField } from '../../../field-shared/components/SearchField';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';

export type CatalogProduct = {
  id: string;
  name: string;
  sku?: string | null;
  unit?: string | null;
  sale_price?: number | null;
};

type Props = {
  client: AxiosInstance;
  label?: string;
  error?: string;
  onSelect: (product: CatalogProduct) => void;
  onQueryChange?: (value: string) => void;
};

function money(value: number): string {
  return value.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function CatalogProductField({ client, label = 'Produto do catálogo', error, onSelect, onQueryChange }: Props) {
  const [query, setQuery] = useState('');
  const [products, setProducts] = useState<CatalogProduct[]>([]);
  const [selected, setSelected] = useState<CatalogProduct | null>(null);

  useEffect(() => {
    const term = query.trim();
    if (term.length < 2 || selected?.name === term) {
      setProducts([]);
      return;
    }
    const timer = setTimeout(() => {
      void client
        .get<{ data: CatalogProduct[] }>('/field/mobile/lookups/catalog-products', { params: { q: term } })
        .then(({ data }) => setProducts(data.data ?? []))
        .catch(() => setProducts([]));
    }, 300);
    return () => clearTimeout(timer);
  }, [client, query, selected?.name]);

  return (
    <View style={{ marginBottom: spacing.sm }}>
      <Text style={{ ...typography.caption, marginBottom: spacing.xs, color: error ? colors.danger : colors.textSecondary }}>{label}</Text>
      <SearchField
        value={query}
        onChangeText={(value) => {
          setQuery(value);
          onQueryChange?.(value);
        }}
        placeholder="Nome ou SKU"
        error={error}
      />
      {products.map((item) => (
        <Pressable
          key={item.id}
          onPress={() => {
            setSelected(item);
            setQuery(item.name);
            setProducts([]);
            onSelect(item);
          }}
          style={{ paddingVertical: spacing.sm }}
        >
          <Text style={typography.subtitle}>{item.name}</Text>
          <Text style={{ ...typography.caption, color: colors.textMuted }}>
            {[item.sku, item.unit, item.sale_price != null ? money(item.sale_price) : null].filter(Boolean).join(' · ')}
          </Text>
        </Pressable>
      ))}
      {selected ? (
        <View
          style={{
            alignSelf: 'flex-start',
            marginTop: spacing.xs,
            paddingHorizontal: 10,
            paddingVertical: 4,
            borderRadius: radius.pill,
            backgroundColor: colors.accentSoft,
          }}
        >
          <Text style={{ ...typography.caption, fontWeight: '600', color: colors.primary }}>{selected.name}</Text>
        </View>
      ) : null}
    </View>
  );
}
