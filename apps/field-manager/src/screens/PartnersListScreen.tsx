import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import { FontAwesome6 } from '@expo/vector-icons';
import { useCallback, useEffect, useState } from 'react';
import { FlatList, RefreshControl, Text, View } from 'react-native';
import { colors, formatHttpError, spacing, typography } from '../../../field-shared';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { SegmentedPills } from '../../../field-shared/components/SegmentedPills';
import { StackScreenHeader } from '../../../field-shared/components/StackScreenHeader';
import { StatusChip } from '../../../field-shared/components/StatusChip';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { ManagerHeaderCreateButton } from '../components/ManagerHeaderCreateButton';
import { ManagerListMetaBar } from '../components/ManagerListMetaBar';
import { ManagerListToolbar } from '../components/ManagerListToolbar';
import { useManagerSession } from '../context/ManagerSessionContext';
import { openHomeScreen } from '../navigation/managerRoutes';
import type { HomeStackParamList, MainTabParamList } from '../navigation/types';

type Row = {
  id: string;
  name?: string;
  document?: string | null;
  email?: string | null;
  phone?: string | null;
  status_label?: string;
  status_tone?: string;
};

export function PartnersListScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'PartnersList'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const tabs = navigation.getParent<BottomTabNavigationProp<MainTabParamList>>();
  const { loadPartners } = useManagerSession();
  const accent = colors.primary;
  const role = route.params.role;

  const [rows, setRows] = useState<Row[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const handle = setTimeout(() => setDebouncedSearch(search.trim()), 400);
    return () => clearTimeout(handle);
  }, [search]);

  const fetchPage = useCallback(
    async (nextPage: number, mode: 'replace' | 'append') => {
      try {
        const result = await loadPartners(role, { page: nextPage, q: debouncedSearch || undefined });
        setLastPage(result.lastPage);
        setTotal(result.total);
        setPage(nextPage);
        setRows((current) => (mode === 'append' ? [...current, ...(result.data as Row[])] : (result.data as Row[])));
        setError('');
      } catch (reason) {
        setError(formatHttpError(reason, 'Não foi possível carregar parceiros.'));
      }
    },
    [debouncedSearch, loadPartners, role],
  );

  useEffect(() => {
    setLoading(true);
    void fetchPage(1, 'replace').finally(() => setLoading(false));
  }, [fetchPage]);

  const switchRole = (next: 'clients' | 'leads') => {
    if (next === role) {
      return;
    }
    navigation.replace('PartnersList', { role: next, title: next === 'clients' ? 'Clientes' : 'Leads' });
  };

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader
        title={route.params.title}
        subtitle={role === 'clients' ? 'Carteira ativa' : 'Prospecção'}
        onBack={() => navigation.goBack()}
        accent={accent}
        trailing={
          role === 'clients' ? (
            <ManagerHeaderCreateButton label="Novo" onPress={() => openHomeScreen(tabs, 'CreateClient')} accentColor={accent} />
          ) : undefined
        }
      />
      <ManagerListToolbar
        search={search}
        onSearchChange={setSearch}
        placeholder="Nome, documento ou e-mail…"
        filters={
          <SegmentedPills
            options={[
              { value: 'clients', label: 'Clientes' },
              { value: 'leads', label: 'Leads' },
            ]}
            value={role}
            onChange={(value) => switchRole(value as 'clients' | 'leads')}
          />
        }
      />
      {!loading && rows.length > 0 ? <ManagerListMetaBar total={total} page={page} lastPage={lastPage} /> : null}
      {error ? <Text style={{ ...typography.body, color: colors.danger, paddingHorizontal: spacing.md }}>{error}</Text> : null}
      <FlatList
        data={rows}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, paddingTop: 0, paddingBottom: tabBarContentPaddingBottom, flexGrow: 1 }}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              setRefreshing(true);
              void fetchPage(1, 'replace').finally(() => setRefreshing(false));
            }}
            tintColor={accent}
          />
        }
        onEndReached={() => {
          if (page < lastPage) {
            void fetchPage(page + 1, 'append');
          }
        }}
        onEndReachedThreshold={0.35}
        ListHeaderComponent={loading && rows.length === 0 ? <VisitListSkeleton rows={3} /> : null}
        ListEmptyComponent={!loading ? <EmptyState title="Nenhum parceiro" subtitle="Ajuste a busca ou cadastre um cliente." /> : null}
        renderItem={({ item }) => (
          <PressableScale
            onPress={() =>
              navigation.navigate('PartnerDetail', { id: item.id, role, title: item.name ?? route.params.title })
            }
            style={{ marginBottom: spacing.sm }}
          >
            <GlassListCard>
              <View style={{ flexDirection: 'row', gap: spacing.sm }}>
                <View
                  style={{
                    width: 40,
                    height: 40,
                    borderRadius: 12,
                    backgroundColor: colors.accentSoft,
                    alignItems: 'center',
                    justifyContent: 'center',
                  }}
                >
                  <FontAwesome6 name={role === 'clients' ? 'building-user' : 'user-tag'} size={16} color={accent} />
                </View>
                <View style={{ flex: 1, minWidth: 0 }}>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm }}>
                    <Text style={{ ...typography.subtitle, flex: 1 }} numberOfLines={1}>
                      {item.name ?? '—'}
                    </Text>
                    {item.status_label ? <StatusChip label={item.status_label} tone={item.status_tone} /> : null}
                  </View>
                  {item.document ? (
                    <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: 4 }}>{item.document}</Text>
                  ) : null}
                  {item.phone || item.email ? (
                    <Text style={{ ...typography.caption, color: colors.textSecondary, marginTop: 2 }} numberOfLines={1}>
                      {[item.phone, item.email].filter(Boolean).join(' · ')}
                    </Text>
                  ) : null}
                </View>
              </View>
            </GlassListCard>
          </PressableScale>
        )}
      />
    </ScreenScaffold>
  );
}
