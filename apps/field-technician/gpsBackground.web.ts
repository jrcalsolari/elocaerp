import AsyncStorage from '@react-native-async-storage/async-storage';

export const FIELD_GPS_BACKGROUND_TASK = 'locerp-field-gps-background';
const PENDING_GPS_KEY = 'locerp-field-gps-pending';

export type PendingGpsPoint = {
  latitude: number;
  longitude: number;
  recorded_at: string;
};

export async function startBackgroundGps(_intervalMs: number): Promise<boolean> {
  return false;
}

export async function stopBackgroundGps(): Promise<void> {}

export async function drainPendingGpsPoints(): Promise<PendingGpsPoint[]> {
  try {
    const raw = await AsyncStorage.getItem(PENDING_GPS_KEY);
    if (!raw) {
      return [];
    }
    await AsyncStorage.removeItem(PENDING_GPS_KEY);
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

export async function appendPendingGpsPoint(point: PendingGpsPoint): Promise<void> {
  try {
    const raw = await AsyncStorage.getItem(PENDING_GPS_KEY);
    const queue: PendingGpsPoint[] = raw ? JSON.parse(raw) : [];
    queue.push(point);
    await AsyncStorage.setItem(PENDING_GPS_KEY, JSON.stringify(queue.slice(-200)));
  } catch {
    // ignore
  }
}
