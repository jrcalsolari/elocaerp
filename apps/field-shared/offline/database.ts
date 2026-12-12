import AsyncStorage from '@react-native-async-storage/async-storage';

const CACHE_VISITS = 'locerp-offline-visits-v2';
const CACHE_PULL = 'locerp-offline-pull-v2';

export type OfflinePullPayload = {
  version?: number;
  cursor?: string;
  visits?: unknown[];
  service_orders?: unknown[];
  mobile_policy?: Record<string, unknown>;
};

export async function savePullPayload(payload: OfflinePullPayload): Promise<void> {
  await AsyncStorage.setItem(CACHE_PULL, JSON.stringify(payload));
  if (payload.visits) {
    await AsyncStorage.setItem(CACHE_VISITS, JSON.stringify(payload.visits));
  }
}

export async function loadCachedVisits(): Promise<unknown[] | null> {
  const raw = await AsyncStorage.getItem(CACHE_VISITS);
  if (!raw) {
    return null;
  }
  try {
    return JSON.parse(raw) as unknown[];
  } catch {
    return null;
  }
}

export async function loadPullPayload(): Promise<OfflinePullPayload | null> {
  const raw = await AsyncStorage.getItem(CACHE_PULL);
  if (!raw) {
    return null;
  }
  try {
    return JSON.parse(raw) as OfflinePullPayload;
  } catch {
    return null;
  }
}

export async function logOfflineError(message: string): Promise<void> {
  const key = 'locerp-offline-errors';
  const raw = await AsyncStorage.getItem(key);
  const list: { id: string; message: string; at: string }[] = raw ? JSON.parse(raw) : [];
  list.unshift({ id: `${Date.now()}`, message, at: new Date().toISOString() });
  await AsyncStorage.setItem(key, JSON.stringify(list.slice(0, 50)));
}

export async function readOfflineErrors(): Promise<{ id: string; message: string; at: string }[]> {
  const raw = await AsyncStorage.getItem('locerp-offline-errors');
  if (!raw) {
    return [];
  }
  try {
    return JSON.parse(raw) as { id: string; message: string; at: string }[];
  } catch {
    return [];
  }
}
