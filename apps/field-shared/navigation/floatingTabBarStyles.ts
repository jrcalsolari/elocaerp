import type { BottomTabNavigationOptions } from '@react-navigation/bottom-tabs';
import type { NavigationState, PartialState } from '@react-navigation/native';
import { getFocusedRouteNameFromRoute } from '@react-navigation/native';
import { Platform, StyleSheet } from 'react-native';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';

/** Folga no fim das listas. A tab bar fica no fluxo, não por cima do conteúdo. */
export const tabBarContentPaddingBottom = 24;

/** Espaço extra quando há CTA fixo no rodapé (sem tab bar). */
export const footerCtaScrollPadding = 100;

type TabState = NavigationState | PartialState<NavigationState>;

/** Oculta tab bar em stacks aninhados (detalhe de visita, criar visita, etc.). */
export function shouldHideFloatingTabBar(state: TabState): boolean {
  const route = state.routes[state.index ?? 0];
  if (!route) {
    return false;
  }
  const nested = getFocusedRouteNameFromRoute(route);
  if (!nested) {
    return false;
  }
  const hideOn: Record<string, string[]> = {
    ActivitiesTab: ['VisitDetail', 'DayNavigation', 'ServiceOrder'],
    VisitsTab: ['VisitDetail', 'CreateVisit'],
    FieldTab: ['VisitDetail', 'CreateVisit', 'MapLive', 'TeamPendings', 'TeamExpenses', 'TeamTickets'],
    HomeTab: [
      'AreaDashboard',
      'CommercialDocumentsList',
      'CommercialDocumentDetail',
      'PartnersList',
      'PartnerDetail',
      'FinancialTitlesList',
      'FinancialTitleDetail',
      'StockBalancesList',
      'CreateClient',
      'CreateQuotation',
      'CreateTicket',
      'CreateSimpleCommercial',
    ],
    MenuTab: [
      'Pendings',
      'Expenses',
      'Productivity',
      'Backpack',
      'SyncQueue',
      'CustomerCreate',
      'Quotations',
      'Tickets',
      'PendingTasks',
      'Reimbursements',
      'StorageHub',
      'Vehicles',
      'StorageRequests',
      'TeamPendings',
      'TeamExpenses',
      'TeamTickets',
    ],
  };
  const list = hideOn[route.name];
  return list != null && list.includes(nested);
}

export function floatingTabBarScreenOptions(activeColor: string): BottomTabNavigationOptions {
  return {
    headerShown: false,
    tabBarActiveTintColor: activeColor,
    tabBarInactiveTintColor: colors.textMuted,
    tabBarShowLabel: true,
    tabBarLabelStyle: {
      ...typography.caption,
      fontSize: 11,
      fontFamily: typography.label.fontFamily,
      marginBottom: Platform.OS === 'ios' ? 0 : 4,
    },
    tabBarStyle: {
      position: 'absolute',
      left: spacing.md,
      right: spacing.md,
      bottom: spacing.md,
      height: 64,
      borderRadius: radius.xl,
      backgroundColor: colors.surface,
      borderTopWidth: 0,
      paddingTop: spacing.sm,
      paddingBottom: Platform.OS === 'ios' ? spacing.sm : spacing.xs,
      ...shadow.tabBar,
    },
    tabBarItemStyle: {
      borderRadius: radius.md,
    },
  };
}

export const floatingTabStyles = StyleSheet.create({
  wrapper: {
    flex: 1,
    backgroundColor: colors.canvas,
  },
});
