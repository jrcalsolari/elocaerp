import axios, { AxiosInstance } from 'axios';
import { Platform } from 'react-native';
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
import { fetchMobileBootstrap, loadCachedBootstrap, type MobileBootstrap } from '../../../field-shared/bootstrap';
import type { DispatchDaySummary } from '../../../field-shared/components/DispatchSummaryBar';
import type { VisitListItem } from '../../../field-shared/components/VisitCard';
import { useNetworkStatus } from '../../../field-shared/hooks/useNetworkStatus';
import { formatHttpError } from '../../../field-shared/httpErrors';
import {
  API_BASE,
  defaultApiHeaders,
  technicianApiHeaders,
} from '../../../field-shared/apiConfig';
import {
  clearStoredAuth,
  generateOpId,
  loadOfflineMode,
  loadStoredAuth,
  readSyncQueue,
  saveOfflineMode,
  saveStoredAuth,
  writeSyncQueue,
  type SyncOperation,
} from '../../../field-shared/storage';
import { loadCachedVisits, savePullPayload } from '../../../field-shared/offline/database';
import type { SyncPushPhase } from '../../../field-shared/syncQueueUi';
import {
  appendPendingGpsPoint,
  drainPendingGpsPoints,
  startBackgroundGps,
  stopBackgroundGps,
} from '../../gpsBackground';
import type { VisitDetailPayload } from '../types/visitDetailPayload';

const DEVICE_UID = 'field-tech-device-1';
const GPS_INTERVAL_MS = Math.max(30, Number(process.env.EXPO_PUBLIC_GPS_INTERVAL ?? 60)) * 1000;

export type VisitListFilters = {
  date: string;
  tab: AgendaTab;
  q?: string;
};

export type Visit = VisitListItem;

type AuthState = { token: string; email: string };

type TechnicianProfile = { id: string; name?: string };

type GeoCoords = { latitude: number; longitude: number };

type FieldSessionValue = {
  bootstrapping: boolean;
  sessionHydrating: boolean;
  sessionBootError: string;
  retrySessionBoot: () => void;
  auth: AuthState | null;
  bootstrap: MobileBootstrap | null;
  technician: TechnicianProfile | null;
  visits: Visit[];
  visitSummary: DispatchDaySummary | null;
  loading: boolean;
  refreshing: boolean;
  syncMessage: string;
  pendingSyncCount: number;
  syncPushPhase: SyncPushPhase;
  offlineMode: boolean;
  isNetworkOnline: boolean | null;
  setOfflineModeEnabled: (enabled: boolean) => Promise<void>;
  refreshSyncQueue: () => Promise<SyncOperation[]>;
  refreshPendingSyncCount: () => Promise<void>;
  notificationUnreadCount: number;
  refreshNotificationUnreadCount: () => Promise<void>;
  client: AxiosInstance;
  login: (email: string, password: string, deviceName: string) => Promise<string | null>;
  logout: () => Promise<void>;
  loadVisits: (mode?: 'initial' | 'refresh', filters?: VisitListFilters) => Promise<void>;
  pullSync: () => Promise<void>;
  pushSync: () => Promise<void>;
  sendCurrentGps: (quiet?: boolean) => Promise<void>;
  openVisit: (visitId: string) => Promise<VisitDetailPayload | null>;
  refreshVisitDetail: (visitId: string) => Promise<VisitDetailPayload | null>;
  queueTransition: (visitId: string, status: string, context?: Record<string, unknown>) => Promise<void>;
  enqueueOperation: (operation: SyncOperation) => Promise<void>;
  listPendings: () => Promise<
    { id: string; title: string; status?: string; service_order_number?: string | null; visit_sequence?: number }[]
  >;
  createPending: (payload: {
    field_visit_id: string;
    title: string;
    description?: string;
  }) => Promise<string | null>;
  listExpenses: () => Promise<
    {
      id: string;
      amount: number;
      description?: string | null;
      status?: string;
      service_order_number?: string | null;
      field_visit_id?: string | null;
      has_receipt?: boolean;
    }[]
  >;
  listVisitExpenses: (visitId: string) => Promise<
    {
      id: string;
      amount: number;
      description?: string | null;
      status?: string;
      has_receipt?: boolean;
      receipt_image?: string | null;
      created_at?: string;
    }[]
  >;
  createExpense: (payload: {
    field_visit_id: string;
    amount: number;
    description?: string;
  }) => Promise<string | null>;
  createVisitAttachment: (payload: {
    field_visit_id: string;
    image_data: string;
    caption?: string;
  }) => Promise<string | null>;
  loadProductivity: () => Promise<{
    completed_30d: number;
    impeded_30d: number;
    scheduled_open: number;
    status_events_30d: number;
    on_site_hours_30d?: number;
    period_days: number;
  }>;
  reorderAgenda: (date: string, visitIds: string[]) => Promise<string | null>;
  suggestOptimize: (date: string) => Promise<
    | {
        date: string;
        current_order: string[];
        suggested_order: string[];
        changed: boolean;
        metrics: { stops: number; with_coords: number };
      }
    | null
  >;
  applyOptimize: (date: string, visitIds: string[]) => Promise<string | null>;
  loadBackpackBalances: () => Promise<{
    warehouse_id: string | null;
    warehouse_name: string | null;
    data: {
      product_id: string;
      name?: string | null;
      sku?: string | null;
      quantity: number;
      reserved_quantity: number;
      available: number;
    }[];
  }>;
};

const FieldSessionContext = createContext<FieldSessionValue | null>(null);

async function resolvePushToken(): Promise<string | undefined> {
  const fromEnv = process.env.EXPO_PUBLIC_DEVICE_PUSH_TOKEN;
  if (fromEnv) {
    return fromEnv;
  }
  if (Platform.OS === 'web') {
    return undefined;
  }
  try {
    const Notifications = await import('expo-notifications');
    const { status } = await Notifications.requestPermissionsAsync();
    if (status !== 'granted') {
      return undefined;
    }
    const token = await Notifications.getExpoPushTokenAsync();
    return token.data;
  } catch {
    return undefined;
  }
}

async function readDevicePosition(): Promise<GeoCoords | null> {
  try {
    const Location = await import('expo-location');
    const permission = await Location.requestForegroundPermissionsAsync();
    if (permission.status !== 'granted') {
      return null;
    }
    const position = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
    return { latitude: position.coords.latitude, longitude: position.coords.longitude };
  } catch {
    return null;
  }
}

export function FieldSessionProvider({ children }: { children: ReactNode }) {
  const [auth, setAuth] = useState<AuthState | null>(null);
  const [bootstrapping, setBootstrapping] = useState(true);
  const [sessionHydrating, setSessionHydrating] = useState(false);
  const [sessionBootError, setSessionBootError] = useState('');
  const [bootstrap, setBootstrap] = useState<MobileBootstrap | null>(null);
  const [technician, setTechnician] = useState<TechnicianProfile | null>(null);
  const [visits, setVisits] = useState<Visit[]>([]);
  const [visitSummary, setVisitSummary] = useState<DispatchDaySummary | null>(null);
  const [loading, setLoading] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [syncMessage, setSyncMessage] = useState('');
  const [pendingSyncCount, setPendingSyncCount] = useState(0);
  const [syncPushPhase, setSyncPushPhase] = useState<SyncPushPhase>('idle');
  const [notificationUnreadCount, setNotificationUnreadCount] = useState(0);
  const [offlineMode, setOfflineMode] = useState(false);
  const isNetworkOnline = useNetworkStatus();
  const prevNetworkOnlineRef = useRef<boolean | null>(null);
  const visitFiltersRef = useRef<VisitListFilters>({ date: todayIsoDate(), tab: 'scheduled' });

  const shouldQueueWrites = offlineMode || isNetworkOnline === false;

  const client = useMemo(() => {
    const instance = axios.create({ baseURL: API_BASE, headers: technicianApiHeaders() });
    instance.interceptors.request.use((config) => {
      if (auth?.token) {
        config.headers.Authorization = `Bearer ${auth.token}`;
      }
      return config;
    });
    return instance;
  }, [auth?.token]);

  const refreshPendingSyncCount = useCallback(async () => {
    if (!auth?.email) {
      setPendingSyncCount(0);
      return;
    }
    const queue = await readSyncQueue(auth.email);
    setPendingSyncCount(queue.length);
  }, [auth?.email]);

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

  const registerPushDevice = useCallback(
    async (technicianId: string, pushToken?: string) => {
      const token = pushToken ?? (await resolvePushToken());
      await client.post('/field/devices/register', {
        field_technician_id: technicianId,
        device_uid: DEVICE_UID,
        platform: 'expo',
        ...(token ? { push_token: token } : {}),
      });
    },
    [client],
  );

  const loadProfile = useCallback(async () => {
    const { data } = await client.get<{ technician: TechnicianProfile | null; message?: string }>('/field/me');
    setTechnician(data.technician);
    if (!data.technician) {
      setSyncMessage(data.message ?? 'Vincule este usuário a um colaborador de campo no ERP.');
      return;
    }
    await registerPushDevice(data.technician.id);
  }, [client, registerPushDevice]);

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

  const loadVisits = useCallback(async (mode: 'initial' | 'refresh' = 'initial', filters?: VisitListFilters) => {
    if (!auth?.token) {
      return;
    }
    if (filters) {
      visitFiltersRef.current = filters;
    }
    const active = visitFiltersRef.current;
    if (mode === 'refresh') {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    try {
      const { data } = await client.get<{ data: Visit[]; meta?: { summary?: DispatchDaySummary } }>(
        '/field/visits',
        {
          params: {
            mine: 1,
            date: active.date,
            tab: active.tab,
            ...(active.q?.trim() ? { q: active.q.trim() } : {}),
          },
        },
      );
      setVisits(data.data ?? []);
      setVisitSummary(data.meta?.summary ?? null);
      await refreshPendingSyncCount();
    } catch (error) {
      setVisits([]);
      setVisitSummary(null);
      setSyncMessage(formatHttpError(error, 'Não foi possível carregar visitas.'));
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [auth?.token, client, refreshPendingSyncCount]);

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
      await loadProfile();
      await refreshPendingSyncCount();
      await refreshNotificationUnreadCount();
      await loadVisits('initial', visitFiltersRef.current);
    } catch (error) {
      setSessionBootError(formatHttpError(error, 'Falha ao preparar o app.'));
    } finally {
      setSessionHydrating(false);
    }
  }, [
    auth?.token,
    loadBootstrap,
    loadProfile,
    loadVisits,
    refreshPendingSyncCount,
    refreshNotificationUnreadCount,
  ]);

  const retrySessionBoot = useCallback(() => {
    void hydrateSession();
  }, [hydrateSession]);

  const postGpsPoint = useCallback(
    async (latitude: number, longitude: number, quiet = false) => {
      if (!technician?.id) {
        return;
      }
      const point = { latitude, longitude, recorded_at: new Date().toISOString() };
      if (shouldQueueWrites) {
        await appendPendingGpsPoint(point);
        if (!quiet) {
          setSyncMessage('GPS guardado. Será enviado quando houver conexão.');
        }
        return;
      }
      try {
        await client.post('/field/gps/batch', {
          field_technician_id: technician.id,
          points: [point],
        });
        if (!quiet) {
          setSyncMessage('Posição GPS enviada');
        }
      } catch {
        await appendPendingGpsPoint(point);
        if (!quiet) {
          setSyncMessage('Falha ao enviar GPS — ponto guardado na fila');
        }
      }
    },
    [client, shouldQueueWrites, technician?.id],
  );

  const flushBackgroundGps = useCallback(
    async (quiet = true) => {
      if (!technician?.id || shouldQueueWrites) {
        return;
      }
      const points = await drainPendingGpsPoints();
      if (points.length === 0) {
        return;
      }
      try {
        await client.post('/field/gps/batch', { field_technician_id: technician.id, points });
        if (!quiet) {
          setSyncMessage(`GPS: ${points.length} ponto(s) enviados`);
        }
      } catch {
        for (const point of points) {
          await appendPendingGpsPoint(point);
        }
      }
    },
    [client, shouldQueueWrites, technician?.id],
  );

  const sendCurrentGps = useCallback(async (quiet = false) => {
    if (!auth?.token || !technician?.id) {
      if (!quiet) {
        setSyncMessage('Vincule um colaborador ao usuário para enviar GPS');
      }
      return;
    }
    const native = await readDevicePosition();
    if (native) {
      await postGpsPoint(native.latitude, native.longitude, quiet);
      return;
    }
    if (typeof navigator !== 'undefined' && navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        (position) => postGpsPoint(position.coords.latitude, position.coords.longitude, quiet),
        () => {
          if (!quiet) {
            setSyncMessage('Não foi possível obter GPS');
          }
        },
      );
    }
  }, [auth?.token, postGpsPoint, technician?.id]);

  const pullSync = useCallback(async () => {
    if (!auth?.token) {
      return;
    }
    try {
      const since = new Date(Date.now() - 14 * 86400000).toISOString();
      const { data } = await client.get<{
        version?: number;
        visits?: Visit[];
        data?: Visit[];
      }>('/field/sync/pull', {
        params: {
          since,
          mine: 1,
          sections: 'visits,service_orders,form_templates,backpack,catalog,assets,pendings,storage_requests',
        },
      });
      await savePullPayload(data);
      setSyncMessage('Agenda atualizada.');
      await loadVisits('refresh');
    } catch (error) {
      const cached = await loadCachedVisits();
      if (cached?.length) {
        setVisits(cached as Visit[]);
        setSyncMessage('Não foi possível atualizar. Mostrando a agenda salva no aparelho.');
      } else {
        setSyncMessage(formatHttpError(error, 'Não foi possível atualizar a agenda.'));
      }
    }
  }, [auth?.token, client, loadVisits]);

  const pushSync = useCallback(async () => {
    if (!auth?.token) {
      return;
    }
    if (syncPushPhase === 'syncing') {
      return;
    }
    const queue = await readSyncQueue(auth.email);
    if (queue.length === 0) {
      setSyncPushPhase('idle');
      setSyncMessage('Fila offline vazia');
      return;
    }
    setSyncPushPhase('syncing');
    try {
      await client.post('/field/sync/push', { operations: queue });
      await writeSyncQueue(auth.email, []);
      setPendingSyncCount(0);
      setSyncPushPhase('idle');
      setSyncMessage(`Push: ${queue.length} operação(ões) enviadas`);
      await loadVisits('refresh');
    } catch (error) {
      setSyncPushPhase('failed');
      setSyncMessage(formatHttpError(error, 'Não foi possível enviar as alterações.'));
    }
  }, [auth?.email, auth?.token, client, loadVisits, syncPushPhase]);

  const openVisit = useCallback(async (visitId: string) => {
    setLoading(true);
    try {
      const { data } = await client.get<VisitDetailPayload>(`/field/visits/${visitId}`);
      return data;
    } catch (error) {
      setSyncMessage(formatHttpError(error, 'Não foi possível abrir a visita.'));
      return null;
    } finally {
      setLoading(false);
    }
  }, [client]);

  const refreshVisitDetail = useCallback(async (visitId: string) => {
    const { data } = await client.get<VisitDetailPayload>(`/field/visits/${visitId}`);
    await loadVisits('refresh');
    return data;
  }, [client, loadVisits]);

  const refreshSyncQueue = useCallback(async () => {
    if (!auth?.email) {
      return [];
    }
    return readSyncQueue(auth.email);
  }, [auth?.email]);

  const enqueueOperation = useCallback(
    async (operation: SyncOperation) => {
      if (!auth) {
        return;
      }
      const queue = await readSyncQueue(auth.email);
      queue.push({ ...operation, op_id: operation.op_id ?? generateOpId() });
      await writeSyncQueue(auth.email, queue);
      setPendingSyncCount(queue.length);
    },
    [auth],
  );

  const setOfflineModeEnabled = useCallback(
    async (enabled: boolean) => {
      if (!auth?.email) {
        return;
      }
      await saveOfflineMode(auth.email, enabled);
      setOfflineMode(enabled);
      setSyncMessage(enabled ? 'Modo offline ativado. As ações ficam guardadas até voltar a conexão.' : 'Modo online restaurado.');
      if (enabled) {
        await pullSync();
      }
    },
    [auth?.email, pullSync],
  );

  const queueTransition = useCallback(
    async (visitId: string, status: string, context?: Record<string, unknown>) => {
      await enqueueOperation({
        kind: 'transition',
        id: visitId,
        status,
        ...(context && Object.keys(context).length > 0 ? { context } : {}),
      });
      setSyncMessage('Situação guardada. Será enviada quando houver conexão.');
    },
    [enqueueOperation],
  );

  const login = useCallback(async (email: string, password: string, deviceName: string) => {
    try {
      const { data } = await axios.post(
        `${API_BASE}/auth/token`,
        { email, password, device_name: deviceName },
        { headers: defaultApiHeaders() },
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
    setTechnician(null);
    setPendingSyncCount(0);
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
      .then(async (stored) => {
        if (stored) {
          setAuth(stored);
          setOfflineMode(await loadOfflineMode(stored.email));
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

  useEffect(() => {
    if (!auth?.token || Platform.OS === 'web') {
      return undefined;
    }
    let subscription: { remove: () => void } | undefined;
    void import('expo-notifications').then((Notifications) => {
      subscription = Notifications.addNotificationReceivedListener(() => {
        refreshNotificationUnreadCount().catch(() => undefined);
      });
    });
    return () => subscription?.remove();
  }, [auth?.token, refreshNotificationUnreadCount]);

  useEffect(() => {
    if (!auth?.token || !technician?.id || Platform.OS === 'web') {
      return undefined;
    }
    let tokenSubscription: { remove: () => void } | undefined;
    void import('expo-notifications').then((Notifications) => {
      if (typeof Notifications.addPushTokenListener !== 'function') {
        return;
      }
      tokenSubscription = Notifications.addPushTokenListener(({ data: token }) => {
        registerPushDevice(technician.id, token).catch(() => undefined);
      });
    });
    return () => tokenSubscription?.remove();
  }, [auth?.token, registerPushDevice, technician?.id]);

  useEffect(() => {
    if (!auth?.token || isNetworkOnline === null) {
      prevNetworkOnlineRef.current = isNetworkOnline;
      return;
    }
    const wasOffline = prevNetworkOnlineRef.current === false;
    prevNetworkOnlineRef.current = isNetworkOnline;
    if (wasOffline && isNetworkOnline && !offlineMode) {
      setSyncMessage('Conexão restaurada — sincronizando…');
      void flushBackgroundGps(true)
        .then(() => sendCurrentGps(true))
        .then(() => pushSync())
        .then(() => loadVisits('refresh', visitFiltersRef.current));
    }
  }, [auth?.token, flushBackgroundGps, isNetworkOnline, loadVisits, offlineMode, pushSync, sendCurrentGps]);

  const trackingLive = useMemo(
    () => visits.some((visit) => visit.status === 'en_route'),
    [visits],
  );

  useEffect(() => {
    if (!auth?.token || !technician?.id || Platform.OS === 'web') {
      return undefined;
    }
    const intervalMs = trackingLive ? Math.min(GPS_INTERVAL_MS, 15_000) : GPS_INTERVAL_MS;
    sendCurrentGps(true);
    flushBackgroundGps(true).catch(() => undefined);
    const timer = setInterval(() => {
      sendCurrentGps(true);
      flushBackgroundGps(true).catch(() => undefined);
    }, intervalMs);
    return () => clearInterval(timer);
  }, [auth?.token, technician?.id, sendCurrentGps, flushBackgroundGps, trackingLive]);

  useEffect(() => {
    if (!technician?.id || Platform.OS === 'web') {
      return undefined;
    }
    let active = true;
    startBackgroundGps(GPS_INTERVAL_MS)
      .then((started) => {
        if (active && started) {
          setSyncMessage('GPS em background ativo');
        }
      })
      .catch(() => undefined);
    return () => {
      active = false;
      stopBackgroundGps().catch(() => undefined);
    };
  }, [technician?.id]);

  const listPendings = useCallback(async () => {
    const { data } = await client.get<{
      data: { id: string; title: string; status?: string; service_order_number?: string | null; visit_sequence?: number }[];
    }>('/field/mobile/pendings');
    return data.data ?? [];
  }, [client]);

  const createPending = useCallback(
    async (payload: { field_visit_id: string; title: string; description?: string }) => {
      if (shouldQueueWrites) {
        await enqueueOperation({ kind: 'pending', payload });
        setSyncMessage('Pendência guardada. Será enviada quando houver conexão.');
        return null;
      }
      try {
        await client.post('/field/mobile/pendings', payload);
        return null;
      } catch (error) {
        if (!axios.isAxiosError(error) || error.response) {
          return formatHttpError(error, 'Não foi possível registrar pendência.');
        }
        await enqueueOperation({ kind: 'pending', payload });
        setSyncMessage('Sem rede. A pendência foi guardada no aparelho.');
        return null;
      }
    },
    [client, enqueueOperation, shouldQueueWrites],
  );

  const listExpenses = useCallback(async () => {
    const { data } = await client.get<{
      data: {
        id: string;
        amount: number;
        description?: string | null;
        status?: string;
        service_order_number?: string | null;
        field_visit_id?: string | null;
        has_receipt?: boolean;
      }[];
    }>('/field/mobile/expenses');
    return data.data ?? [];
  }, [client]);

  const listVisitExpenses = useCallback(
    async (visitId: string) => {
      const { data } = await client.get<{
        data: {
          id: string;
          amount: number;
          description?: string | null;
          status?: string;
          has_receipt?: boolean;
          receipt_image?: string | null;
          created_at?: string;
        }[];
      }>(`/field/visits/${visitId}/expenses`);
      return data.data ?? [];
    },
    [client],
  );

  const createVisitAttachment = useCallback(
    async (payload: { field_visit_id: string; image_data: string; caption?: string }) => {
      if (shouldQueueWrites) {
        await enqueueOperation({ kind: 'attachment', payload });
        setSyncMessage('Foto guardada. Será enviada quando houver conexão.');
        return null;
      }
      try {
        await client.post(`/field/visits/${payload.field_visit_id}/attachments`, {
          image_data: payload.image_data,
          caption: payload.caption,
        });
        return null;
      } catch (error) {
        if (!axios.isAxiosError(error) || error.response) {
          return formatHttpError(error, 'Não foi possível anexar a foto.');
        }
        await enqueueOperation({ kind: 'attachment', payload });
        setSyncMessage('Sem rede. A foto foi guardada no aparelho.');
        return null;
      }
    },
    [client, enqueueOperation, shouldQueueWrites],
  );

  const createExpense = useCallback(
    async (payload: {
      field_visit_id: string;
      amount: number;
      description?: string;
      receipt_image?: string;
    }) => {
      if (shouldQueueWrites) {
        await enqueueOperation({ kind: 'expense', payload });
        setSyncMessage('Despesa guardada. Será enviada quando houver conexão.');
        return null;
      }
      try {
        await client.post('/field/mobile/expenses', payload);
        return null;
      } catch (error) {
        if (!axios.isAxiosError(error) || error.response) {
          return formatHttpError(error, 'Não foi possível registrar despesa.');
        }
        await enqueueOperation({ kind: 'expense', payload });
        setSyncMessage('Sem rede. A despesa foi guardada no aparelho.');
        return null;
      }
    },
    [client, enqueueOperation, shouldQueueWrites],
  );

  const loadProductivity = useCallback(async () => {
    const { data } = await client.get<{
      completed_30d: number;
      impeded_30d: number;
      scheduled_open: number;
      status_events_30d: number;
      on_site_hours_30d?: number;
      period_days: number;
    }>('/field/mobile/productivity');
    return data;
  }, [client]);

  const reorderAgenda = useCallback(
    async (date: string, visitIds: string[]) => {
      try {
        await client.post('/field/mobile/agenda/reorder', { date, visit_ids: visitIds });
        await loadVisits('refresh', visitFiltersRef.current);
        return null;
      } catch (error) {
        return formatHttpError(error, 'Não foi possível reordenar a agenda.');
      }
    },
    [client, loadVisits],
  );

  const suggestOptimize = useCallback(
    async (date: string) => {
      try {
        const { data } = await client.post<{
          date: string;
          current_order: string[];
          suggested_order: string[];
          changed: boolean;
          metrics: { stops: number; with_coords: number };
        }>('/field/mobile/agenda/suggest-optimize', { date });
        return data;
      } catch {
        return null;
      }
    },
    [client],
  );

  const applyOptimize = useCallback(
    async (date: string, visitIds: string[]) => {
      try {
        await client.post('/field/mobile/agenda/apply-optimize', { date, visit_ids: visitIds });
        await loadVisits('refresh', visitFiltersRef.current);
        return null;
      } catch (error) {
        return formatHttpError(error, 'Não foi possível aplicar a ordem sugerida.');
      }
    },
    [client, loadVisits],
  );

  const loadBackpackBalances = useCallback(async () => {
    const { data } = await client.get<{
      warehouse_id: string | null;
      warehouse_name: string | null;
      data: {
        product_id: string;
        name?: string | null;
        sku?: string | null;
        quantity: number;
        reserved_quantity: number;
        available: number;
      }[];
    }>('/field/mobile/backpack/balances');
    return data;
  }, [client]);

  const value: FieldSessionValue = {
    bootstrapping,
    sessionHydrating,
    sessionBootError,
    retrySessionBoot,
    auth,
    bootstrap,
    technician,
    visits,
    visitSummary,
    loading,
    refreshing,
    syncMessage,
    pendingSyncCount,
    syncPushPhase,
    offlineMode,
    isNetworkOnline,
    setOfflineModeEnabled,
    refreshSyncQueue,
    refreshPendingSyncCount,
    notificationUnreadCount,
    refreshNotificationUnreadCount,
    client,
    login,
    logout,
    loadVisits,
    pullSync,
    pushSync,
    sendCurrentGps,
    openVisit,
    refreshVisitDetail,
    queueTransition,
    enqueueOperation,
    listPendings,
    createPending,
    listExpenses,
    listVisitExpenses,
    createExpense,
    createVisitAttachment,
    loadProductivity,
    reorderAgenda,
    suggestOptimize,
    applyOptimize,
    loadBackpackBalances,
  };

  return <FieldSessionContext.Provider value={value}>{children}</FieldSessionContext.Provider>;
}

export function useFieldSession(): FieldSessionValue {
  const ctx = useContext(FieldSessionContext);
  if (!ctx) {
    throw new Error('useFieldSession must be used within FieldSessionProvider');
  }
  return ctx;
}
