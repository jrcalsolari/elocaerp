import { FontAwesome6 } from '@expo/vector-icons';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { RefreshControl, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors, formatHttpError, spacing, typography } from '../../../field-shared';
import { CompactMetricGrid, type CompactMetricItem } from '../../../field-shared/components/CompactMetricGrid';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { GreetingHeader } from '../../../field-shared/components/GreetingHeader';
import { metricToneFromCockpit } from '../../../field-shared/components/MetricCard';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { SectionHeader } from '../../../field-shared/components/SectionHeader';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { CockpitChartView } from '../components/cockpit/CockpitChartView';
import type { CockpitChartModel } from '../components/cockpit/cockpitChartTypes';
import { formatBrl } from '../components/cockpit/cockpitFormat';
import { useManagerSession } from '../context/ManagerSessionContext';

type CockpitWidget = {
  key: string;
  label: string;
  value: number;
  format?: string;
  tone?: string;
  icon?: keyof typeof FontAwesome6.glyphMap;
  size?: string;
};

/** Gráficos principais do cockpit Geral — ordem pensada para mobile. */
const HOME_DASHBOARD_CHART_IDS = [
  'cashflow',
  'cashflow_14d',
  'today_pie',
  'general_document_mix',
  'rentals_monthly',
  'operational_mix',
  'general_sales_6m',
  'general_tickets_14d',
  'general_overdue_receivable_pct',
] as const;

const HOME_KPI_KEYS = [
  'receivable_overdue',
  'payable_overdue',
  'receivable_today',
  'payable_today',
  'active_rentals',
  'open_shipments',
] as const;

function widgetToMetric(widget: CockpitWidget): CompactMetricItem {
  const isMoney = widget.format === 'money';
  return {
    key: widget.key,
    label: widget.label,
    value: widget.value,
    displayOverride: isMoney ? formatBrl(widget.value, true) : undefined,
    tone: metricToneFromCockpit(widget.tone),
    icon: widget.icon as CompactMetricItem['icon'],
  };
}

export function HomeLauncherScreen() {
  const { bootstrap, loadCockpitTab } = useManagerSession();
  const insets = useSafeAreaInsets();
  const accent = colors.primary;

  const [widgets, setWidgets] = useState<CockpitWidget[]>([]);
  const [charts, setCharts] = useState<CockpitChartModel[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');

  const fetchDashboard = useCallback(async () => {
    setError('');
    try {
      const payload = await loadCockpitTab('geral');
      setWidgets((payload.widgets ?? []) as CockpitWidget[]);
      setCharts((payload.charts ?? []) as CockpitChartModel[]);
    } catch (reason) {
      setError(formatHttpError(reason, 'Não foi possível carregar o painel.'));
    }
  }, [loadCockpitTab]);

  useEffect(() => {
    setLoading(true);
    void fetchDashboard().finally(() => setLoading(false));
  }, [fetchDashboard]);

  const onRefresh = async () => {
    setRefreshing(true);
    await fetchDashboard();
    setRefreshing(false);
  };

  const metricItems = useMemo(() => {
    const byKey = new Map(widgets.map((widget) => [widget.key, widget]));
    const ordered = HOME_KPI_KEYS.map((key) => byKey.get(key)).filter((widget): widget is CockpitWidget => widget != null);
    return ordered.map(widgetToMetric);
  }, [widgets]);

  const visibleCharts = useMemo(() => {
    const byId = new Map(charts.map((chart) => [chart.id, chart]));
    const ordered = HOME_DASHBOARD_CHART_IDS.map((id) => byId.get(id)).filter((chart): chart is CockpitChartModel => chart != null);
    if (ordered.length > 0) {
      return ordered;
    }
    return charts.slice(0, 8);
  }, [charts]);

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <ScrollView
        contentContainerStyle={{
          padding: spacing.md,
          paddingTop: insets.top + spacing.md,
          paddingBottom: tabBarContentPaddingBottom,
        }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void onRefresh()} tintColor={accent} />}
      >
        <GreetingHeader
          displayName={bootstrap?.company_name ?? 'Gestor'}
          accent={accent}
          companyName={bootstrap?.company_name}
          logoUrl={bootstrap?.logo_url}
        />
        <Text style={{ ...typography.body, color: colors.textSecondary, marginBottom: spacing.md }}>
          Visão geral da empresa. Listas, cadastros e módulos estão na aba Conta.
        </Text>
        {error ? <Text style={{ ...typography.body, color: colors.danger, marginBottom: spacing.sm }}>{error}</Text> : null}

        {loading && widgets.length === 0 ? <VisitListSkeleton rows={3} /> : null}

        {metricItems.length > 0 ? (
          <FadeInUp>
            <SectionHeader title="Resumo do dia" />
            <CompactMetricGrid items={metricItems} columns={3} accentColor={accent} />
          </FadeInUp>
        ) : null}

        <SectionHeader title="Gráficos" trailing={<Text style={{ ...typography.caption, color: colors.textMuted }}>Cockpit geral</Text>} />
        {loading && visibleCharts.length === 0 ? <VisitListSkeleton rows={2} /> : null}
        {visibleCharts.map((chart, index) => (
          <FadeInUp key={chart.id} delay={index * 30}>
            <CockpitChartView chart={chart} />
          </FadeInUp>
        ))}

        {!loading && visibleCharts.length === 0 && !error ? (
          <View style={{ paddingVertical: spacing.lg }}>
            <Text style={{ ...typography.caption, color: colors.textMuted, textAlign: 'center' }}>
              Nenhum gráfico disponível. Verifique permissões ou dados do tenant.
            </Text>
          </View>
        ) : null}
      </ScrollView>
    </ScreenScaffold>
  );
}
