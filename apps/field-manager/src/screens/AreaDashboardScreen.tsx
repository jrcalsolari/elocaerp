import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RouteProp } from '@react-navigation/native';
import { FontAwesome6 } from '@expo/vector-icons';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { RefreshControl, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors, formatHttpError, spacing, typography } from '../../../field-shared';
import { CompactMetricGrid, type CompactMetricItem } from '../../../field-shared/components/CompactMetricGrid';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { MenuScreenLink } from '../../../field-shared/components/MenuScreenLink';
import { metricToneFromCockpit } from '../../../field-shared/components/MetricCard';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { SectionHeader } from '../../../field-shared/components/SectionHeader';
import { StackScreenHeader } from '../../../field-shared/components/StackScreenHeader';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { managerAreaById } from '../config/managerAreas';
import { useManagerSession } from '../context/ManagerSessionContext';
import { CockpitChartView } from '../components/cockpit/CockpitChartView';
import type { CockpitChartModel } from '../components/cockpit/cockpitChartTypes';
import type { HomeStackParamList } from '../navigation/types';

type CockpitWidget = { key: string; label: string; value: number; tone?: string };
const WIDGET_ICONS: Record<string, keyof typeof FontAwesome6.glyphMap> = {
  field_visits_today: 'calendar-day',
  field_visits_tomorrow: 'calendar-plus',
  field_visits_overdue: 'triangle-exclamation',
  field_visits_in_progress: 'person-digging',
};

export function AreaDashboardScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'AreaDashboard'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { loadCockpitTab, loadPartnerRoleTotals } = useManagerSession();
  const insets = useSafeAreaInsets();
  const accent = colors.primary;
  const area = managerAreaById(route.params.areaId);

  const [widgets, setWidgets] = useState<CockpitWidget[]>([]);
  const [charts, setCharts] = useState<CockpitChartModel[]>([]);
  const [clientTotals, setClientTotals] = useState<{ clients: number; leads: number } | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');

  const fetchData = useCallback(async () => {
    if (!area) {
      return;
    }
    setError('');
    try {
      if (area.id === 'clientes') {
        const totals = await loadPartnerRoleTotals();
        setClientTotals(totals);
        setWidgets([
          { key: 'clients', label: 'Clientes', value: totals.clients, tone: 'success' },
          { key: 'leads', label: 'Leads', value: totals.leads, tone: 'neutral' },
        ]);
        setCharts([]);
      } else if (area.cockpitTab) {
        const primary = await loadCockpitTab(area.cockpitTab);
        let mergedWidgets = primary.widgets;
        let mergedCharts = primary.charts;
        if (area.secondaryCockpitTab) {
          const secondary = await loadCockpitTab(area.secondaryCockpitTab);
          mergedWidgets = [...mergedWidgets, ...secondary.widgets];
          mergedCharts = [...mergedCharts, ...secondary.charts];
        }
        setWidgets(mergedWidgets);
        setCharts(mergedCharts);
        setClientTotals(null);
      }
    } catch (reason) {
      setError(formatHttpError(reason, 'Não foi possível carregar o painel.'));
    }
  }, [area, loadCockpitTab, loadPartnerRoleTotals]);

  useEffect(() => {
    setLoading(true);
    void fetchData().finally(() => setLoading(false));
  }, [fetchData]);

  const onRefresh = async () => {
    setRefreshing(true);
    await fetchData();
    setRefreshing(false);
  };

  const metricItems: CompactMetricItem[] = useMemo(() => {
    return widgets.map((widget, index) => ({
      key: widget.key,
      label: widget.label,
      value: widget.value,
      tone: metricToneFromCockpit(widget.tone),
      icon: WIDGET_ICONS[widget.key] ?? (index === 0 ? 'chart-line' : 'hashtag'),
    }));
  }, [widgets]);

  if (!area) {
    return (
      <ScreenScaffold>
        <Text style={{ ...typography.body, color: colors.danger }}>Área desconhecida.</Text>
      </ScreenScaffold>
    );
  }

  const openCommercialList = () => {
    if (!area.commercialType) {
      return;
    }
    navigation.navigate('CommercialDocumentsList', {
      type: area.commercialType,
      title: area.title,
      areaId: area.id,
    });
  };

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader title={area.title} subtitle={area.subtitle} onBack={() => navigation.goBack()} accent={accent} />
      <ScrollView
        contentContainerStyle={{
          padding: spacing.md,
          paddingTop: spacing.sm,
          paddingBottom: tabBarContentPaddingBottom + insets.bottom,
        }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void onRefresh()} tintColor={accent} />}
      >
        {loading && widgets.length === 0 ? <VisitListSkeleton rows={2} /> : null}
        {error ? <Text style={{ ...typography.body, color: colors.danger, marginBottom: spacing.md }}>{error}</Text> : null}

        {metricItems.length > 0 ? (
          <FadeInUp>
            <SectionHeader title="Indicadores" />
            <CompactMetricGrid items={metricItems} columns={3} accentColor={accent} />
          </FadeInUp>
        ) : null}

        {charts.map((chart) => (
          <CockpitChartView key={chart.id} chart={chart} />
        ))}

        <SectionHeader title="Consultar e criar" />
        <MenuGlassSection>
          {area.id === 'clientes' ? (
            <>
              <MenuScreenLink
                icon="users"
                label="Clientes"
                subtitle={`${clientTotals?.clients ?? '—'} cadastros`}
                onPress={() => navigation.navigate('PartnersList', { role: 'clients', title: 'Clientes' })}
              />
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink
                icon="user-plus"
                label="Leads"
                subtitle={`${clientTotals?.leads ?? '—'} em prospecção`}
                onPress={() => navigation.navigate('PartnersList', { role: 'leads', title: 'Leads' })}
              />
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink icon="circle-plus" label="Novo cliente" onPress={() => navigation.navigate('CreateClient')} />
            </>
          ) : null}

          {area.commercialType ? (
            <MenuScreenLink
              icon="list"
              label={`Lista de ${area.title.toLowerCase()}`}
              onPress={openCommercialList}
            />
          ) : null}

          {area.id === 'financeiro' ? (
            <>
              <MenuScreenLink
                icon="arrow-down"
                label="Contas a receber"
                onPress={() => navigation.navigate('FinancialTitlesList', { type: 'receivable', title: 'A receber' })}
              />
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink
                icon="arrow-up"
                label="Contas a pagar"
                onPress={() => navigation.navigate('FinancialTitlesList', { type: 'payable', title: 'A pagar' })}
              />
            </>
          ) : null}

          {area.id === 'operacao' ? (
            <>
              <MenuScreenLink
                icon="screwdriver-wrench"
                label="Ordens de serviço"
                onPress={() =>
                  navigation.navigate('CommercialDocumentsList', {
                    type: 'service_order',
                    title: 'Ordens de serviço',
                    areaId: 'operacao',
                  })
                }
              />
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink
                icon="boxes-stacked"
                label="Saldos de estoque"
                onPress={() => navigation.navigate('StockBalancesList', { title: 'Estoque' })}
              />
            </>
          ) : null}

          {area.id === 'orcamentos' ? (
            <>
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink icon="circle-plus" label="Novo orçamento" onPress={() => navigation.navigate('CreateQuotation')} />
            </>
          ) : null}

          {area.id === 'chamados' ? (
            <>
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink icon="circle-plus" label="Novo chamado" onPress={() => navigation.navigate('CreateTicket')} />
            </>
          ) : null}

          {area.id === 'locacoes' ? (
            <>
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink
                icon="circle-plus"
                label="Nova locação"
                onPress={() => navigation.navigate('CreateSimpleCommercial', { type: 'rental', title: 'Nova locação' })}
              />
            </>
          ) : null}

          {area.id === 'vendas' ? (
            <>
              <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
              <MenuScreenLink
                icon="circle-plus"
                label="Nova venda"
                onPress={() => navigation.navigate('CreateSimpleCommercial', { type: 'sale', title: 'Nova venda' })}
              />
            </>
          ) : null}
        </MenuGlassSection>
      </ScrollView>
    </ScreenScaffold>
  );
}
