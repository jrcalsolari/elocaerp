import axios, { AxiosInstance } from 'axios';
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from 'react';
import { type AgendaTab, todayIsoDate } from '../../../field-shared/agenda';
import { API_BASE, managerApiHeaders } from '../../../field-shared/apiConfig';
import { fetchMobileBootstrap, loadCachedBootstrap, type MobileBootstrap } from '../../../field-shared/bootstrap';
import type { VisitListItem } from '../../../field-shared/components/VisitCard';
import { formatHttpError } from '../../../field-shared/httpErrors';
import { clearStoredAuth, loadStoredAuth, saveStoredAuth } from '../../../field-shared/storage';
import type { ManagerAreaId } from '../config/managerAreas';
import { managerAreaById } from '../config/managerAreas';
import type { ManagerVisitDetailPayload } from '../types/managerVisitDetailPayload';

type PaginatedMeta = { last_page?: number; total?: number };

function paginated<T>(payload: { data?: T[]; meta?: PaginatedMeta }): { data: T[]; lastPage: number; total: number } {
  return {
    data: payload.data ?? [],
    lastPage: payload.meta?.last_page ?? 1,
    total: payload.meta?.total ?? (payload.data?.length ?? 0),
  };
}

function partnerNameFromDocument(row: Record<string, unknown>): string | null {
  const parties = row.parties as { partner?: { name?: string }; role?: string }[] | undefined;
  if (!parties?.length) {
    return null;
  }
  const customer = parties.find((party) => party.role === 'customer' || party.role === 'client');
  return customer?.partner?.name ?? parties[0]?.partner?.name ?? null;
}

export type FieldTechnicianOption = { id: string; name: string };

export type DispatchDaySummary = {
  scheduled: number;
  impeded: number;
  completed: number;
  total: number;
};
type AuthState = { token: string; email: string };

export type ManagerVisitFilters = {
  date?: string;
  tab?: AgendaTab;
  q?: string;
  technician_id?: string;
};

type ManagerSessionValue = {
  bootstrapping: boolean;
  sessionHydrating: boolean;
  sessionBootError: string;
  retrySessionBoot: () => void;
  auth: AuthState | null;
  bootstrap: MobileBootstrap | null;
  visits: VisitListItem[];
  visitSummary: DispatchDaySummary | null;
  loading: boolean;
  refreshing: boolean;
  listError: string;
  technicians: FieldTechnicianOption[];
  notificationUnreadCount: number;
  refreshNotificationUnreadCount: () => Promise<void>;
  client: AxiosInstance;
  login: (email: string, password: string, deviceName: string) => Promise<string | null>;
  logout: () => Promise<void>;
  loadVisits: (mode?: 'initial' | 'refresh', filters?: ManagerVisitFilters) => Promise<void>;
  openVisit: (visitId: string) => Promise<ManagerVisitDetailPayload | null>;
  transitionVisit: (visitId: string, status: string, extra?: Record<string, unknown>) => Promise<string | null>;
  updateDispatch: (
    visitId: string,
    payload: { responsible_technician_id?: string | null; scheduled_at?: string | null },
  ) => Promise<string | null>;
  optimizeRoute: (technicianId: string, date: string) => Promise<string | null>;
  searchCustomers: (q: string) => Promise<{ id: string; name: string }[]>;
  loadPartnerAddresses: (partnerId: string) => Promise<{ id: string; label: string }[]>;
  loadActivityTypes: () => Promise<{ id: string; name: string; color?: string | null }[]>;
  loadBranches: () => Promise<{ id: string; name: string }[]>;
  createDispatchVisit: (payload: {
    partner_id: string;
    partner_address_id?: string;
    branch_id?: string;
    field_activity_type_id?: string;
    scheduled_at: string;
    responsible_technician_id: string;
    notes?: string;
  }) => Promise<{ visitId: string } | string>;
  loadFieldDashboard: () => Promise<{
    widgets: { key: string; label: string; value: number; tone?: string }[];
    charts: {
      id: string;
      title: string;
      categories?: string[];
      series?: { data?: Array<number | { name?: string; y?: number }> }[];
    }[];
  }>;
  loadCockpitTab: (tab: string) => Promise<{
    widgets: { key: string; label: string; value: number; tone?: string }[];
    charts: {
      id: string;
      title: string;
      categories?: string[];
      series?: { data?: Array<number | { name?: string; y?: number }> }[];
    }[];
  }>;
  loadPartnerRoleTotals: () => Promise<{ clients: number; leads: number }>;
  loadAreaBadges: (areaIds: string[]) => Promise<{ key: string; value: number }[]>;
  loadPartners: (
    role: 'clients' | 'leads',
    params?: { page?: number; q?: string },
  ) => Promise<{ data: Record<string, unknown>[]; lastPage: number; total: number }>;
  loadPartner: (role: 'clients' | 'leads', id: string) => Promise<Record<string, unknown>>;
  loadCommercialDocuments: (
    type: string,
    params?: { page?: number; q?: string },
  ) => Promise<{ data: Record<string, unknown>[]; lastPage: number; total: number }>;
  loadCommercialDocument: (id: string) => Promise<Record<string, unknown>>;
  loadFinancialTitles: (
    type: 'receivable' | 'payable',
    params?: { page?: number; q?: string },
  ) => Promise<{ data: Record<string, unknown>[]; lastPage: number; total: number }>;
  loadFinancialTitle: (id: string) => Promise<Record<string, unknown>>;
  loadStockBalances: () => Promise<Record<string, unknown>[]>;
  lookupProducts: (q: string) => Promise<{ id: string; name: string; sku?: string | null; sale_price?: number | null }[]>;
  searchPartnersList: (q: string) => Promise<{ id: string; name: string; document?: string | null }[]>;
  createClientPartner: (payload: Record<string, unknown>) => Promise<void>;
  createCommercialDocument: (payload: Record<string, unknown>) => Promise<{ id: string }>;
  loadTeamDay: (date: string) => Promise<{
    date: string;
    technicians: {
      field_technician_id: string;
      name: string | null;
      visits_by_status: Record<string, number>;
      visits_total: number;
    }[];
  }>;
  loadTeamPendings: () => Promise<
    {
      id: string;
      title: string;
      status?: string;
      service_order_number?: string | null;
      visit_sequence?: number | null;
    }[]
  >;
  loadTeamExpenses: () => Promise<
    {
      id: string;
      amount: number;
      description?: string | null;
      status?: string;
      service_order_number?: string | null;
      created_at?: string | null;
    }[]
  >;
  loadTeamTickets: () => Promise<
    {
      id: string;
      number?: string | null;
      subject?: string | null;
      customer_name?: string | null;
      status_label?: string | null;
      priority_label?: string | null;
    }[]
  >;
  loadDispatchCalendar: (
    from: string,
    to: string,
    technicianId?: string,
  ) => Promise<
    { date: string; scheduled: number; impeded: number; completed: number; total: number }[]
  >;
};

const ManagerSessionContext = createContext<ManagerSessionValue | null>(null);

export function ManagerSessionProvider({ children }: { children: ReactNode }) {
  const [auth, setAuth] = useState<AuthState | null>(null);
  const [bootstrapping, setBootstrapping] = useState(true);
  const [sessionHydrating, setSessionHydrating] = useState(false);
  const [sessionBootError, setSessionBootError] = useState('');
  const [bootstrap, setBootstrap] = useState<MobileBootstrap | null>(null);
  const [visits, setVisits] = useState<VisitListItem[]>([]);
  const [visitSummary, setVisitSummary] = useState<DispatchDaySummary | null>(null);
  const [loading, setLoading] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [listError, setListError] = useState('');
  const [technicians, setTechnicians] = useState<FieldTechnicianOption[]>([]);
  const [notificationUnreadCount, setNotificationUnreadCount] = useState(0);
  const filtersRef = useRef<ManagerVisitFilters>({ date: todayIsoDate(), tab: 'scheduled' });

  const client = useMemo(() => {
    const instance = axios.create({ baseURL: API_BASE, headers: managerApiHeaders() });
    instance.interceptors.request.use((config) => {
      if (auth?.token) {
        config.headers.Authorization = `Bearer ${auth.token}`;
      }
      return config;
    });
    return instance;
  }, [auth?.token]);

  const refreshNotificationUnreadCount = useCallback(async () => {
    if (!auth?.token) {
      setNotificationUnreadCount(0);
      return;
    }
    try {
      const { data } = await client.get<{ meta?: { unread_count?: number } }>('/field/mobile/notifications');
      setNotificationUnreadCount(data.meta?.unread_count ?? 0);
    } catch {
      setNotificationUnreadCount(0);
    }
  }, [auth?.token, client]);

  const loadTechnicians = useCallback(async () => {
    try {
      const { data } = await client.get<{ data: FieldTechnicianOption[] }>('/field/mobile/technicians');
      setTechnicians(data.data ?? []);
    } catch {
      setTechnicians([]);
    }
  }, [client]);

  const loadBootstrap = useCallback(async (): Promise<MobileBootstrap | null> => {
    try {
      const data = await fetchMobileBootstrap(client);
      setBootstrap(data);
      return data;
    } catch {
      const cached = await loadCachedBootstrap();
      if (cached) {
        setBootstrap(cached);
        return cached;
      }
      return null;
    }
  }, [client]);

  const loadVisits = useCallback(async (mode: 'initial' | 'refresh' = 'initial', filters?: ManagerVisitFilters) => {
    if (!auth?.token) {
      return;
    }
    if (filters) {
      filtersRef.current = filters;
    }
    const active = filtersRef.current;
    if (mode === 'refresh') {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    setListError('');
    try {
      const { data } = await client.get<{ data: VisitListItem[]; meta?: { summary?: DispatchDaySummary } }>(
        '/field/visits',
        {
          params: {
            date: active.date,
            tab: active.tab ?? 'scheduled',
            ...(active.q?.trim() ? { q: active.q.trim() } : {}),
            ...(active.technician_id ? { technician_id: active.technician_id } : {}),
          },
        },
      );
      setVisits(data.data ?? []);
      setVisitSummary(data.meta?.summary ?? null);
    } catch (error) {
      setVisits([]);
      setVisitSummary(null);
      setListError(formatHttpError(error, 'Não foi possível carregar visitas.'));
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [auth?.token, client]);

  const hydrateSession = useCallback(async () => {
    if (!auth?.token) {
      return;
    }
    setSessionHydrating(true);
    setSessionBootError('');
    try {
      const boot = await loadBootstrap();
      if (!boot) {
        throw new Error('Sem conexão e sem dados locais da empresa.');
      }
      await loadTechnicians();
      await refreshNotificationUnreadCount();
      await loadVisits('initial', filtersRef.current);
    } catch (error) {
      setSessionBootError(formatHttpError(error, 'Falha ao preparar o app.'));
    } finally {
      setSessionHydrating(false);
    }
  }, [auth?.token, loadBootstrap, loadTechnicians, loadVisits, refreshNotificationUnreadCount]);

  const retrySessionBoot = useCallback(() => {
    void hydrateSession();
  }, [hydrateSession]);

  const openVisit = useCallback(async (visitId: string) => {
    try {
      const { data } = await client.get<ManagerVisitDetailPayload>(`/field/visits/${visitId}`);
      return data;
    } catch (error) {
      setListError(formatHttpError(error, 'Não foi possível abrir a visita.'));
      return null;
    }
  }, [client]);

  const searchCustomers = useCallback(
    async (q: string) => {
      const { data } = await client.get<{ data: { id: string; name: string }[] }>(
        '/field/mobile/lookups/customers',
        { params: { q } },
      );
      return data.data ?? [];
    },
    [client],
  );

  const loadPartnerAddresses = useCallback(
    async (partnerId: string) => {
      const { data } = await client.get<{ data: { id: string; label: string }[] }>(
        '/field/mobile/lookups/partner-addresses',
        { params: { partner_id: partnerId } },
      );
      return data.data ?? [];
    },
    [client],
  );

  const loadActivityTypes = useCallback(async () => {
    const { data } = await client.get<{ data: { id: string; name: string; color?: string | null }[] }>(
      '/field/mobile/lookups/activity-types',
    );
    return data.data ?? [];
  }, [client]);

  const loadBranches = useCallback(async () => {
    const { data } = await client.get<{ data: { id: string; name: string }[] }>('/field/mobile/lookups/branches');
    return data.data ?? [];
  }, [client]);

  const loadCockpitTab = useCallback(async (tab: string) => {
    const { data } = await client.get<{
      widgets?: { key: string; label: string; value: number; tone?: string }[];
      charts?: {
        id: string;
        type?: string;
        title: string;
        subtitle?: string;
        categories?: string[];
        series?: { name?: string; data?: Array<number | { name?: string; y?: number }> }[];
        height?: number;
        emptyMessage?: string;
        value?: number;
        valuePrefix?: string;
      }[];
    }>('/cockpit/metrics', { params: { tab } });

    return {
      widgets: data.widgets ?? [],
      charts: data.charts ?? [],
    };
  }, [client]);

  const loadFieldDashboard = useCallback(async () => loadCockpitTab('campo'), [loadCockpitTab]);

  const loadPartnerRoleTotals = useCallback(async () => {
    const [clientsRes, leadsRes] = await Promise.all([
      client.get<{ meta?: PaginatedMeta }>('/partners/clients', { params: { per_page: 1 } }),
      client.get<{ meta?: PaginatedMeta }>('/partners/leads', { params: { per_page: 1 } }),
    ]);
    return {
      clients: clientsRes.data.meta?.total ?? 0,
      leads: leadsRes.data.meta?.total ?? 0,
    };
  }, [client]);

  const loadAreaBadges = useCallback(
    async (areaIds: string[]) => {
      const results: { key: string; value: number }[] = [];
      await Promise.all(
        areaIds.map(async (areaId) => {
          const area = managerAreaById(areaId as ManagerAreaId);
          if (!area) {
            return;
          }
          try {
            if (area.id === 'clientes') {
              const totals = await loadPartnerRoleTotals();
              results.push({ key: area.id, value: totals.clients + totals.leads });
              return;
            }
            if (area.cockpitTab) {
              const dashboard = await loadCockpitTab(area.cockpitTab);
              const primary = dashboard.widgets[0]?.value ?? 0;
              results.push({ key: area.id, value: primary });
              return;
            }
            if (area.commercialType) {
              const { total } = paginated(
                (
                  await client.get<{ data?: unknown[]; meta?: PaginatedMeta }>('/commercial-documents', {
                    params: { type: area.commercialType, per_page: 1 },
                  })
                ).data,
              );
              results.push({ key: area.id, value: total });
            }
          } catch {
            results.push({ key: area.id, value: 0 });
          }
        }),
      );
      return results;
    },
    [client, loadCockpitTab, loadPartnerRoleTotals],
  );

  const loadPartners = useCallback(
    async (role: 'clients' | 'leads', params?: { page?: number; q?: string }) => {
      const { data } = await client.get<{ data?: Record<string, unknown>[]; meta?: PaginatedMeta }>(
        `/partners/${role}`,
        {
          params: {
            page: params?.page ?? 1,
            per_page: 20,
            ...(params?.q?.trim() ? { q: params.q.trim() } : {}),
          },
        },
      );
      return paginated(data);
    },
    [client],
  );

  const loadPartner = useCallback(
    async (role: 'clients' | 'leads', id: string) => {
      const { data } = await client.get<Record<string, unknown>>(`/partners/${role}/${id}`);
      if (data && typeof data === 'object' && 'data' in data && data.data) {
        return data.data as Record<string, unknown>;
      }
      return data;
    },
    [client],
  );

  const loadCommercialDocuments = useCallback(
    async (type: string, params?: { page?: number; q?: string }) => {
      const { data } = await client.get<{ data?: Record<string, unknown>[]; meta?: PaginatedMeta }>(
        '/commercial-documents',
        {
          params: {
            type,
            page: params?.page ?? 1,
            per_page: 20,
            ...(params?.q?.trim() ? { q: params.q.trim() } : {}),
          },
        },
      );
      const page = paginated(data);
      return {
        ...page,
        data: page.data.map((row) => ({
          ...row,
          partner_name: partnerNameFromDocument(row),
        })),
      };
    },
    [client],
  );

  const loadCommercialDocument = useCallback(async (id: string) => {
    const { data } = await client.get<Record<string, unknown>>(`/commercial-documents/${id}`);
    if (data && typeof data === 'object' && 'data' in data && data.data) {
      return data.data as Record<string, unknown>;
    }
    return data;
  }, [client]);

  const loadFinancialTitles = useCallback(
    async (type: 'receivable' | 'payable', params?: { page?: number; q?: string }) => {
      const { data } = await client.get<{ data?: Record<string, unknown>[]; meta?: PaginatedMeta }>(
        '/financial-titles',
        {
          params: {
            type,
            page: params?.page ?? 1,
            per_page: 20,
            ...(params?.q?.trim() ? { q: params.q.trim() } : {}),
          },
        },
      );
      return paginated(data);
    },
    [client],
  );

  const loadFinancialTitle = useCallback(async (id: string) => {
    const { data } = await client.get<Record<string, unknown>>(`/financial-titles/${id}`);
    if (data && typeof data === 'object' && 'data' in data && data.data) {
      return data.data as Record<string, unknown>;
    }
    return data;
  }, [client]);

  const loadStockBalances = useCallback(async () => {
    const { data } = await client.get<{ data?: Record<string, unknown>[] }>('/stock-balances', {
      params: { per_page: 50 },
    });
    return data.data ?? [];
  }, [client]);

  const lookupProducts = useCallback(
    async (q: string) => {
      const { data } = await client.get<{ data?: { id: string; name: string; sku?: string | null; sale_price?: number | null }[] }>(
        '/products',
        {
          params: { q, per_page: 20 },
        },
      );
      return data.data ?? [];
    },
    [client],
  );

  const searchPartnersList = useCallback(
    async (q: string) => {
      const { data } = await client.get<{ data?: { id: string; name: string; document?: string | null }[] }>(
        '/partners/clients',
        {
          params: { q, per_page: 20 },
        },
      );
      return (data.data ?? []).map((row) => ({ id: row.id, name: row.name, document: row.document }));
    },
    [client],
  );

  const createClientPartner = useCallback(
    async (payload: Record<string, unknown>) => {
      await client.post('/partners/clients', payload);
    },
    [client],
  );

  const createCommercialDocument = useCallback(
    async (payload: Record<string, unknown>) => {
      const { data } = await client.post<{ data?: { id: string } }>('/commercial-documents', payload);
      const id = data.data?.id;
      if (!id) {
        throw new Error('Resposta inválida ao criar documento.');
      }
      return { id };
    },
    [client],
  );

  const loadTeamDay = useCallback(async (date: string) => {
    const { data } = await client.get<{
      data?: {
        date: string;
        technicians: {
          field_technician_id: string;
          name: string | null;
          visits_by_status: Record<string, number>;
          visits_total: number;
        }[];
      };
    }>('/field/mobile/manager/summary', { params: { date } });

    return data.data ?? { date, technicians: [] };
  }, [client]);

  const loadTeamPendings = useCallback(async () => {
    const { data } = await client.get<{
      data?: {
        id: string;
        title: string;
        status?: string;
        service_order_number?: string | null;
        visit_sequence?: number | null;
      }[];
    }>('/field/mobile/pendings');

    return data.data ?? [];
  }, [client]);

  const loadTeamExpenses = useCallback(async () => {
    const { data } = await client.get<{
      data?: {
        id: string;
        amount: number;
        description?: string | null;
        status?: string;
        service_order_number?: string | null;
        created_at?: string | null;
      }[];
    }>('/field/mobile/expenses');

    return data.data ?? [];
  }, [client]);

  const loadTeamTickets = useCallback(async () => {
    const { data } = await client.get<{
      data?: {
        id: string;
        number?: string | null;
        subject?: string | null;
        customer_name?: string | null;
        status_label?: string | null;
        priority_label?: string | null;
      }[];
    }>('/field/mobile/tickets');

    return data.data ?? [];
  }, [client]);

  const loadDispatchCalendar = useCallback(
    async (from: string, to: string, technicianId?: string) => {
      const { data } = await client.get<{
        data: { date: string; scheduled: number; impeded: number; completed: number; total: number }[];
      }>('/field/mobile/dispatch/calendar', {
        params: {
          from,
          to,
          ...(technicianId ? { technician_id: technicianId } : {}),
        },
      });
      return data.data ?? [];
    },
    [client],
  );

  const createDispatchVisit = useCallback(
    async (payload: {
      partner_id: string;
      partner_address_id?: string;
      branch_id?: string;
      field_activity_type_id?: string;
      scheduled_at: string;
      responsible_technician_id: string;
      notes?: string;
    }) => {
      try {
        const { data } = await client.post<{ data: { id: string } }>('/field/mobile/dispatch/visits', payload);
        await loadVisits('refresh');
        const visitId = data.data?.id;
        if (!visitId) {
          return 'Resposta inválida ao criar visita.';
        }
        return { visitId };
      } catch (error) {
        return formatHttpError(error, 'Não foi possível criar a visita.');
      }
    },
    [client, loadVisits],
  );

  const optimizeRoute = useCallback(async (technicianId: string, date: string) => {
    try {
      await client.post('/field/mobile/dispatch/optimize', { technician_id: technicianId, date });
      await loadVisits('refresh');
      return null;
    } catch (error) {
      return formatHttpError(error, 'Não foi possível otimizar a rota.');
    }
  }, [client, loadVisits]);

  const updateDispatch = useCallback(
    async (visitId: string, payload: { responsible_technician_id?: string | null; scheduled_at?: string | null }) => {
      try {
        await client.patch(`/field/visits/${visitId}/dispatch`, payload);
        await loadVisits('refresh');
        return null;
      } catch (error) {
        return formatHttpError(error, 'Falha ao atualizar despacho.');
      }
    },
    [client, loadVisits],
  );

  const transitionVisit = useCallback(async (visitId: string, status: string, extra: Record<string, unknown> = {}) => {
    try {
      await client.post(`/field/visits/${visitId}/transition`, { status, ...extra });
      await loadVisits('refresh');
      return null;
    } catch (error) {
      return formatHttpError(error, 'Falha na transição.');
    }
  }, [client, loadVisits]);

  const login = useCallback(async (email: string, password: string, deviceName: string) => {
    try {
      const { data } = await axios.post(
        `${API_BASE}/auth/token`,
        { email, password, device_name: deviceName },
        { headers: managerApiHeaders() },
      );
      const token = data.access_token as string;
      const nextAuth = { token, email };
      setAuth(nextAuth);
      await saveStoredAuth(nextAuth);
      return null;
    } catch (error) {
      return formatHttpError(error, 'Falha no login.');
    }
  }, []);

  const logout = useCallback(async () => {
    if (auth) {
      await clearStoredAuth(auth.email);
    }
    setAuth(null);
    setVisits([]);
    const cached = await loadCachedBootstrap();
    setBootstrap(cached);
  }, [auth]);

  useEffect(() => {
    loadCachedBootstrap().then((cached) => {
      if (cached) {
        setBootstrap(cached);
      }
    });
    loadStoredAuth()
      .then((stored) => {
        if (stored) {
          setAuth(stored);
        }
      })
      .finally(() => setBootstrapping(false));
  }, []);

  useEffect(() => {
    if (!auth) {
      setSessionHydrating(false);
      setSessionBootError('');
      return;
    }
    void hydrateSession();
  }, [auth, hydrateSession]);

  const value: ManagerSessionValue = {
    bootstrapping,
    sessionHydrating,
    sessionBootError,
    retrySessionBoot,
    auth,
    bootstrap,
    visits,
    visitSummary,
    loading,
    refreshing,
    listError,
    technicians,
    notificationUnreadCount,
    refreshNotificationUnreadCount,
    client,
    login,
    logout,
    loadVisits,
    openVisit,
    transitionVisit,
    updateDispatch,
    optimizeRoute,
    searchCustomers,
    loadPartnerAddresses,
    loadActivityTypes,
    loadBranches,
    createDispatchVisit,
    loadFieldDashboard,
    loadCockpitTab,
    loadPartnerRoleTotals,
    loadAreaBadges,
    loadPartners,
    loadPartner,
    loadCommercialDocuments,
    loadCommercialDocument,
    loadFinancialTitles,
    loadFinancialTitle,
    loadStockBalances,
    lookupProducts,
    searchPartnersList,
    createClientPartner,
    createCommercialDocument,
    loadTeamDay,
    loadTeamPendings,
    loadTeamExpenses,
    loadTeamTickets,
    loadDispatchCalendar,
  };

  return <ManagerSessionContext.Provider value={value}>{children}</ManagerSessionContext.Provider>;
}

export function useManagerSession(): ManagerSessionValue {
  const ctx = useContext(ManagerSessionContext);
  if (!ctx) {
    throw new Error('useManagerSession must be used within ManagerSessionProvider');
  }
  return ctx;
}
