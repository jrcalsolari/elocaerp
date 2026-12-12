import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import type { MenuStackParamList } from '../navigation/types';

type BalanceRow = {
  product_id: string;
  name?: string | null;
  sku?: string | null;
  unit?: string | null;
  quantity: number;
  reserved_quantity: number;
  available: number;
};

export function BackpackScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const { loadBackpackBalances, bootstrap } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const insets = useSafeAreaInsets();
  const [warehouseName, setWarehouseName] = useState<string | null>(null);
  const [items, setItems] = useState<BalanceRow[]>([]);
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(true);

  const refresh = useCallback(async () => {
    setLoading(true);
    setMessage('');
    try {
      const result = await loadBackpackBalances();
      setWarehouseName(result.warehouse_name);
      setItems(result.data);
      if (!result.warehouse_id) {
        setMessage('Nenhuma mochila vinculada ao seu cadastro.');
      }
    } catch {
      setMessage('Não foi possível carregar saldos.');
    } finally {
      setLoading(false);
    }
  }, [loadBackpackBalances]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const totalAvailable = useMemo(() => items.reduce((sum, row) => sum + row.available, 0), [items]);

  return (
    <FieldStackScaffold
      title="Mochila"
      subtitle={warehouseName ?? 'Peças e materiais de campo'}
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={primary}
      metrics={[
        { icon: 'box', label: 'Disponível', value: totalAvailable },
        { icon: 'boxes-stacked', label: 'Itens', value: items.length },
      ]}
    >
      {message ? (
        <Text style={{ ...typography.body, paddingHorizontal: spacing.md, marginBottom: spacing.sm, color: colors.textSecondary }}>
          {message}
        </Text>
      ) : null}

      {loading && items.length === 0 ? (
        <VisitListSkeleton rows={4} />
      ) : null}

      {!loading && items.length === 0 && !message ? (
        <EmptyState title="Sem itens no catálogo Field" message="Saldos zerados ou catálogo vazio." icon="box-open" />
      ) : null}

      <FlatList
        data={items}
        keyExtractor={(row) => row.product_id}
        contentContainerStyle={{ padding: spacing.md, paddingBottom: spacing.xxl + insets.bottom }}
        refreshing={loading}
        onRefresh={() => void refresh()}
        renderItem={({ item, index }) => (
          <FadeInUp delay={index * 24}>
            <GlassListCard>
              <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: spacing.md }}>
                <View
                  style={{
                    minWidth: 56,
                    paddingVertical: spacing.sm,
                    paddingHorizontal: spacing.sm,
                    borderRadius: radius.md,
                    backgroundColor: colors.surfaceMuted,
                    alignItems: 'center',
                  }}
                >
                  <Text style={{ ...typography.timeHero, fontSize: 22 }}>{item.available}</Text>
                  <Text style={{ ...typography.caption, color: colors.textMuted }}>disp.</Text>
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={typography.subtitle}>{item.name ?? 'Produto'}</Text>
                  {item.sku ? <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>SKU {item.sku}</Text> : null}
                  <Text style={{ ...typography.caption, marginTop: spacing.xs, color: colors.textSecondary }}>
                    Físico {item.quantity}
                    {item.unit ? ` ${item.unit}` : ''} · Reservado {item.reserved_quantity} · Disponível {item.available}
                  </Text>
                </View>
              </View>
            </GlassListCard>
          </FadeInUp>
        )}
      />
    </FieldStackScaffold>
  );
}
