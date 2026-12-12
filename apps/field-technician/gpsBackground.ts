import AsyncStorage from '@react-native-async-storage/async-storage';
import * as Location from 'expo-location';
import * as TaskManager from 'expo-task-manager';

export const FIELD_GPS_BACKGROUND_TASK = 'locerp-field-gps-background';
const PENDING_GPS_KEY = 'locerp-field-gps-pending';

export type PendingGpsPoint = {
  latitude: number;
  longitude: number;
  recorded_at: string;
};

TaskManager.defineTask(FIELD_GPS_BACKGROUND_TASK, async ({ data, error }) => {
  if (error) {
    return;
  }

  const locations = (data as { locations?: Location.LocationObject[] })?.locations ?? [];
  if (locations.length === 0) {
    return;
  }

  const latest = locations[locations.length - 1];
  const point: PendingGpsPoint = {
    latitude: latest.coords.latitude,
    longitude: latest.coords.longitude,
    recorded_at: new Date(latest.timestamp).toISOString(),
  };

  try {
    const raw = await AsyncStorage.getItem(PENDING_GPS_KEY);
    const queue: PendingGpsPoint[] = raw ? JSON.parse(raw) : [];
    queue.push(point);
    await AsyncStorage.setItem(PENDING_GPS_KEY, JSON.stringify(queue.slice(-200)));
  } catch {
    // ignore storage errors in background
  }
});

export async function startBackgroundGps(intervalMs: number): Promise<boolean> {
  const permission = await Location.requestBackgroundPermissionsAsync();
  if (permission.status !== 'granted') {
    return false;
  }

  const started = await Location.hasStartedLocationUpdatesAsync(FIELD_GPS_BACKGROUND_TASK);
  if (started) {
    return true;
  }

  await Location.startLocationUpdatesAsync(FIELD_GPS_BACKGROUND_TASK, {
    accuracy: Location.Accuracy.Balanced,
    timeInterval: intervalMs,
    distanceInterval: 25,
    showsBackgroundLocationIndicator: true,
    foregroundService: {
      notificationTitle: 'Gestão Hub Campo',
      notificationBody: 'Rastreamento GPS ativo',
    },
  });

  return true;
}

export async function stopBackgroundGps(): Promise<void> {
  const started = await Location.hasStartedLocationUpdatesAsync(FIELD_GPS_BACKGROUND_TASK);
  if (started) {
    await Location.stopLocationUpdatesAsync(FIELD_GPS_BACKGROUND_TASK);
  }
}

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
