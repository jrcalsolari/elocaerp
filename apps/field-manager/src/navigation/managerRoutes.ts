import { CommonActions } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { ManagerAreaId } from '../config/managerAreas';
import { managerAreaById } from '../config/managerAreas';
import type { HomeStackParamList, MainTabParamList } from './types';

type Tabs = BottomTabNavigationProp<MainTabParamList> | undefined;

/**
 * Abre uma tela na pilha Home resetando rotas anteriores (evita empilhar telas na web).
 */
export function openHomeScreen<S extends keyof HomeStackParamList>(
  tabs: Tabs,
  screen: S,
  params?: HomeStackParamList[S],
): void {
  if (!tabs) {
    return;
  }

  const rootState = tabs.getState();
  const homeTabIndex = rootState.routes.findIndex((route) => route.name === 'HomeTab');
  if (homeTabIndex < 0) {
    return;
  }

  tabs.dispatch(
    CommonActions.reset({
      index: homeTabIndex,
      routes: rootState.routes.map((route) => {
        if (route.name !== 'HomeTab') {
          return route;
        }

        return {
          ...route,
          state: {
            routes: [{ name: 'HomeLauncher' }, { name: screen, params }],
            index: 1,
          },
        };
      }),
    }),
  );
}

export function openAreaDashboard(tabs: Tabs, areaId: ManagerAreaId): void {
  openHomeScreen(tabs, 'AreaDashboard', { areaId });
}

export function openCommercialList(tabs: Tabs, type: string, title: string, areaId?: ManagerAreaId): void {
  openHomeScreen(tabs, 'CommercialDocumentsList', { type, title, areaId });
}

export function openPartnersList(tabs: Tabs, role: 'clients' | 'leads', title: string): void {
  openHomeScreen(tabs, 'PartnersList', { role, title });
}

export function openFinancialList(tabs: Tabs, type: 'receivable' | 'payable', title: string): void {
  openHomeScreen(tabs, 'FinancialTitlesList', { type, title });
}

export function openCreateForArea(tabs: Tabs, areaId: ManagerAreaId): void {
  const area = managerAreaById(areaId);
  if (!area) {
    return;
  }
  if (areaId === 'clientes') {
    openHomeScreen(tabs, 'CreateClient');
    return;
  }
  if (areaId === 'orcamentos') {
    openHomeScreen(tabs, 'CreateQuotation');
    return;
  }
  if (areaId === 'chamados') {
    openHomeScreen(tabs, 'CreateTicket');
    return;
  }
  if (areaId === 'locacoes') {
    openHomeScreen(tabs, 'CreateSimpleCommercial', { type: 'rental', title: 'Nova locação' });
    return;
  }
  if (areaId === 'vendas') {
    openHomeScreen(tabs, 'CreateSimpleCommercial', { type: 'sale', title: 'Nova venda' });
  }
}

export function openCreateForCommercialType(tabs: Tabs, commercialType: string): void {
  switch (commercialType) {
    case 'quotation':
      openHomeScreen(tabs, 'CreateQuotation');
      break;
    case 'ticket':
      openHomeScreen(tabs, 'CreateTicket');
      break;
    case 'rental':
      openHomeScreen(tabs, 'CreateSimpleCommercial', { type: 'rental', title: 'Nova locação' });
      break;
    case 'sale':
      openHomeScreen(tabs, 'CreateSimpleCommercial', { type: 'sale', title: 'Nova venda' });
      break;
    default:
      break;
  }
}
