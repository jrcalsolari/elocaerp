import type { FontAwesome6 } from '@expo/vector-icons';

export type ManagerAreaId =
  | 'campo'
  | 'clientes'
  | 'vendas'
  | 'locacoes'
  | 'orcamentos'
  | 'chamados'
  | 'financeiro'
  | 'operacao';

export type ManagerAreaDefinition = {
  id: ManagerAreaId;
  title: string;
  subtitle: string;
  icon: keyof typeof FontAwesome6.glyphMap;
  /** Aba do cockpit; omitir em clientes (totais via API de parceiros). */
  cockpitTab?: string;
  /** Segunda aba opcional (operação: estoque). */
  secondaryCockpitTab?: string;
  moduleKey?: keyof import('../../../field-shared/bootstrap').MobileBootstrap['modules'];
  /** Documento comercial para listagem. */
  commercialType?: string;
  partnerRole?: 'clients' | 'leads';
  financialType?: 'receivable' | 'payable';
  /** Rota na aba Campo em vez da Home. */
  fieldTab?: boolean;
};

export const MANAGER_AREAS: ManagerAreaDefinition[] = [
  {
    id: 'campo',
    title: 'Campo',
    subtitle: 'Visitas, equipe e despacho',
    icon: 'map-location-dot',
    cockpitTab: 'campo',
    fieldTab: true,
  },
  {
    id: 'clientes',
    title: 'Clientes',
    subtitle: 'Carteira e leads',
    icon: 'address-book',
    partnerRole: 'clients',
  },
  {
    id: 'vendas',
    title: 'Vendas',
    subtitle: 'Pedidos e faturamento',
    icon: 'cart-shopping',
    cockpitTab: 'vendas',
    commercialType: 'sale',
  },
  {
    id: 'locacoes',
    title: 'Locações',
    subtitle: 'Contratos e logística',
    icon: 'truck-ramp-box',
    cockpitTab: 'locacoes',
    commercialType: 'rental',
  },
  {
    id: 'orcamentos',
    title: 'Orçamentos',
    subtitle: 'Propostas comerciais',
    icon: 'file-invoice',
    cockpitTab: 'comercial',
    commercialType: 'quotation',
  },
  {
    id: 'chamados',
    title: 'Chamados',
    subtitle: 'Atendimentos e SLA',
    icon: 'headset',
    cockpitTab: 'atendimentos',
    commercialType: 'ticket',
    moduleKey: 'service_request',
  },
  {
    id: 'financeiro',
    title: 'Financeiro',
    subtitle: 'A receber e a pagar',
    icon: 'coins',
    cockpitTab: 'financeiro',
  },
  {
    id: 'operacao',
    title: 'Operação',
    subtitle: 'O.S. e estoque',
    icon: 'screwdriver-wrench',
    cockpitTab: 'os',
    secondaryCockpitTab: 'estoque',
    commercialType: 'service_order',
  },
];

export function managerAreaById(id: ManagerAreaId): ManagerAreaDefinition | undefined {
  return MANAGER_AREAS.find((area) => area.id === id);
}

