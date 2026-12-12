import type { NavigatorScreenParams } from '@react-navigation/native';
import type { AgendaTab } from '../../../field-shared/agenda';
import type { ManagerAreaId } from '../config/managerAreas';
import type { ManagerVisitDetailPayload } from '../types/managerVisitDetailPayload';

export type VisitsStackParamList = {
  VisitsList: { date?: string; tab?: AgendaTab; calendarView?: boolean; technicianId?: string } | undefined;
  CreateVisit: { defaultDate?: string };
  VisitDetail: { initial: ManagerVisitDetailPayload };
};

export type FieldStackParamList = {
  FieldDashboard: undefined;
  VisitsList: VisitsStackParamList['VisitsList'];
  CreateVisit: VisitsStackParamList['CreateVisit'];
  VisitDetail: VisitsStackParamList['VisitDetail'];
  MapLive: undefined;
  TeamPendings: undefined;
  TeamExpenses: undefined;
  TeamTickets: undefined;
};

export type HomeStackParamList = {
  HomeLauncher: undefined;
  AreaDashboard: { areaId: ManagerAreaId };
  CommercialDocumentsList: { type: string; title: string; areaId?: ManagerAreaId };
  CommercialDocumentDetail: { id: string; title?: string };
  PartnersList: { role: 'clients' | 'leads'; title: string };
  PartnerDetail: { id: string; role: 'clients' | 'leads'; title?: string };
  FinancialTitlesList: { type: 'receivable' | 'payable'; title: string };
  FinancialTitleDetail: { id: string; title?: string };
  StockBalancesList: { title?: string };
  CreateClient: undefined;
  CreateQuotation: undefined;
  CreateTicket: undefined;
  CreateSimpleCommercial: { type: 'rental' | 'sale'; title: string };
};

export type MenuStackParamList = {
  MenuHome: undefined;
  TeamPendings: undefined;
  TeamExpenses: undefined;
  TeamTickets: undefined;
};

export type MainTabParamList = {
  HomeTab: NavigatorScreenParams<HomeStackParamList>;
  FieldTab: NavigatorScreenParams<FieldStackParamList>;
  NotificationsTab: undefined;
  MenuTab: NavigatorScreenParams<MenuStackParamList>;
};

/** @deprecated use FieldTab / HomeTab */
export type LegacyMainTab = {
  SummaryTab: undefined;
  VisitsTab: NavigatorScreenParams<VisitsStackParamList>;
  MapTab: undefined;
};
