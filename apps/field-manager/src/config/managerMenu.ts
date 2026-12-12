import type { FontAwesome6 } from '@expo/vector-icons';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { todayIsoDate } from '../../../field-shared/agenda';
import type { MainTabParamList, MenuStackParamList } from '../navigation/types';
import {
  openAreaDashboard,
  openCommercialList,
  openCreateForArea,
  openFinancialList,
  openHomeScreen,
  openPartnersList,
} from '../navigation/managerRoutes';
import type { ManagerAreaId } from './managerAreas';

export type ManagerMenuLink = {
  icon: keyof typeof FontAwesome6.glyphMap;
  label: string;
  subtitle?: string;
  onPress: (ctx: ManagerMenuContext) => void;
};

export type ManagerMenuSection = {
  title: string;
  links: ManagerMenuLink[];
};

export type ManagerMenuContext = {
  tabs: BottomTabNavigationProp<MainTabParamList> | undefined;
  menu: NativeStackNavigationProp<MenuStackParamList>;
};

function areaLink(areaId: ManagerAreaId, icon: keyof typeof FontAwesome6.glyphMap, label: string, subtitle: string): ManagerMenuLink {
  return {
    icon,
    label,
    subtitle,
    onPress: ({ tabs }) => openAreaDashboard(tabs, areaId),
  };
}

export function buildManagerMenuSections(ctx: ManagerMenuContext, modules: Record<string, boolean>): ManagerMenuSection[] {
  const serviceRequestOn = modules.service_request !== false;

  const gestao: ManagerMenuLink[] = [
    {
      icon: 'gauge-high',
      label: 'Painel geral (Início)',
      subtitle: 'Gráficos e resumo financeiro',
      onPress: ({ tabs }) => tabs?.navigate('HomeTab', { screen: 'HomeLauncher' }),
    },
    areaLink('clientes', 'address-book', 'Clientes', 'Carteira, leads e cadastro'),
    areaLink('orcamentos', 'file-invoice', 'Orçamentos', 'Propostas e conversões'),
    areaLink('vendas', 'cart-shopping', 'Vendas', 'Pedidos e faturamento'),
    areaLink('locacoes', 'truck-ramp-box', 'Locações', 'Contratos e logística'),
  ];

  if (serviceRequestOn) {
    gestao.push(areaLink('chamados', 'headset', 'Chamados', 'SLA e atendimento'));
  }

  gestao.push(
    areaLink('financeiro', 'coins', 'Financeiro', 'A receber e a pagar'),
    areaLink('operacao', 'screwdriver-wrench', 'Operação', 'O.S. e estoque'),
  );

  const consultas: ManagerMenuLink[] = [
    {
      icon: 'users',
      label: 'Lista de clientes',
      onPress: ({ tabs }) => openPartnersList(tabs, 'clients', 'Clientes'),
    },
    {
      icon: 'user-plus',
      label: 'Lista de leads',
      onPress: ({ tabs }) => openPartnersList(tabs, 'leads', 'Leads'),
    },
    {
      icon: 'file-invoice-dollar',
      label: 'Orçamentos (lista)',
      onPress: ({ tabs }) => openCommercialList(tabs, 'quotation', 'Orçamentos', 'orcamentos'),
    },
    {
      icon: 'cart-shopping',
      label: 'Vendas (lista)',
      onPress: ({ tabs }) => openCommercialList(tabs, 'sale', 'Vendas', 'vendas'),
    },
    {
      icon: 'truck-ramp-box',
      label: 'Locações (lista)',
      onPress: ({ tabs }) => openCommercialList(tabs, 'rental', 'Locações', 'locacoes'),
    },
    {
      icon: 'arrow-down',
      label: 'Contas a receber',
      onPress: ({ tabs }) => openFinancialList(tabs, 'receivable', 'A receber'),
    },
    {
      icon: 'arrow-up',
      label: 'Contas a pagar',
      onPress: ({ tabs }) => openFinancialList(tabs, 'payable', 'A pagar'),
    },
    {
      icon: 'boxes-stacked',
      label: 'Saldos de estoque',
      onPress: ({ tabs }) => openHomeScreen(tabs, 'StockBalancesList', { title: 'Estoque' }),
    },
  ];

  if (serviceRequestOn) {
    consultas.splice(5, 0, {
      icon: 'headset',
      label: 'Chamados (lista)',
      onPress: ({ tabs }) => openCommercialList(tabs, 'ticket', 'Chamados', 'chamados'),
    });
  }

  const criar: ManagerMenuLink[] = [
    {
      icon: 'user-plus',
      label: 'Novo cliente',
      onPress: ({ tabs }) => openCreateForArea(tabs, 'clientes'),
    },
    {
      icon: 'file-circle-plus',
      label: 'Novo orçamento',
      onPress: ({ tabs }) => openCreateForArea(tabs, 'orcamentos'),
    },
    {
      icon: 'cart-plus',
      label: 'Nova venda',
      onPress: ({ tabs }) => openCreateForArea(tabs, 'vendas'),
    },
    {
      icon: 'truck',
      label: 'Nova locação',
      onPress: ({ tabs }) => openCreateForArea(tabs, 'locacoes'),
    },
  ];

  if (serviceRequestOn) {
    criar.push({
      icon: 'ticket',
      label: 'Novo chamado',
      onPress: ({ tabs }) => openCreateForArea(tabs, 'chamados'),
    });
  }

  const campo: ManagerMenuLink[] = [
    {
      icon: 'chart-line',
      label: 'Painel de campo',
      subtitle: 'Indicadores da equipe',
      onPress: ({ tabs }) => tabs?.navigate('FieldTab', { screen: 'FieldDashboard' }),
    },
    {
      icon: 'circle-plus',
      label: 'Nova visita',
      onPress: ({ tabs }) =>
        tabs?.navigate('FieldTab', { screen: 'CreateVisit', params: { defaultDate: todayIsoDate() } }),
    },
    {
      icon: 'calendar-day',
      label: 'Despacho de hoje',
      onPress: ({ tabs }) =>
        tabs?.navigate('FieldTab', {
          screen: 'VisitsList',
          params: { date: todayIsoDate(), technicianId: undefined },
        }),
    },
    {
      icon: 'map-location-dot',
      label: 'Mapa ao vivo',
      onPress: ({ tabs }) => tabs?.navigate('FieldTab', { screen: 'MapLive' }),
    },
    {
      icon: 'clipboard-list',
      label: 'Pendências da equipe',
      onPress: ({ menu }) => menu.navigate('TeamPendings'),
    },
    {
      icon: 'wallet',
      label: 'Despesas da equipe',
      onPress: ({ menu }) => menu.navigate('TeamExpenses'),
    },
    {
      icon: 'ticket',
      label: 'Chamados em campo',
      onPress: ({ menu }) => menu.navigate('TeamTickets'),
    },
  ];

  return [
    { title: 'Gestão no celular', links: gestao },
    { title: 'Consultas rápidas', links: consultas },
    { title: 'Criar no Despacho', links: criar },
    { title: 'Campo e equipe', links: campo },
  ];
}
