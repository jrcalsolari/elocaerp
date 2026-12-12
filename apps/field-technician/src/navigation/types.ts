import type { NavigatorScreenParams } from '@react-navigation/native';
import type { VisitDetailPayload } from '../types/visitDetailPayload';

export type ActivitiesStackParamList = {
  ActivitiesList: undefined;
  VisitDetail: { initial: VisitDetailPayload };
  ServiceOrder: { initial: VisitDetailPayload };
  DayNavigation: { date: string; focusVisitId?: string };
};

export type MenuStackParamList = {
  MenuHome: undefined;
  Pendings: { visitId?: string } | undefined;
  Expenses: { visitId?: string } | undefined;
  Reimbursements: undefined;
  StorageHub: { visitId?: string } | undefined;
  Quotations: undefined;
  Vehicles: undefined;
  Tickets: undefined;
  CustomerCreate: undefined;
  PendingTasks: undefined;
  StorageRequests: { visitId?: string } | undefined;
  Productivity: undefined;
  Backpack: undefined;
  SyncQueue: undefined;
};

export type MainTabParamList = {
  ActivitiesTab: NavigatorScreenParams<ActivitiesStackParamList>;
  MapTab: undefined;
  NotificationsTab: undefined;
  MenuTab: NavigatorScreenParams<MenuStackParamList>;
};
