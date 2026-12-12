import AsyncStorage from '@react-native-async-storage/async-storage';
import type { AxiosInstance } from 'axios';
import { applyFieldStatusCatalogs, type FieldStatusCatalogKey } from './fieldStatusCatalog';

const CACHE_KEY = 'locerp-field-mobile-bootstrap';

export type MobileBootstrap = {
  company_name: string;
  logo_url: string | null;
  theme: {
    primary: string;
    header: string;
    manager_header: string;
  };
  modules: Record<string, boolean>;
  mobile_settings?: {
    check_in_radius_meters?: number;
    enforce_completion_checklist?: boolean;
    allow_reorder_agenda?: boolean;
    allow_out_of_order_start?: boolean;
    allow_photo_gallery?: boolean;
  };
  /** Rótulos de situação por entidade (tenant status_definitions). */
  status_catalogs?: Partial<Record<FieldStatusCatalogKey, Record<string, string>>>;
};

export function applyBootstrapSideEffects(data: MobileBootstrap): void {
  applyFieldStatusCatalogs(data.status_catalogs);
}

export async function loadCachedBootstrap(): Promise<MobileBootstrap | null> {
  try {
    const raw = await AsyncStorage.getItem(CACHE_KEY);
    if (!raw) {
      return null;
    }
    const parsed = JSON.parse(raw) as MobileBootstrap;
    applyBootstrapSideEffects(parsed);
    return parsed;
  } catch {
    return null;
  }
}

export async function cacheBootstrap(data: MobileBootstrap): Promise<void> {
  await AsyncStorage.setItem(CACHE_KEY, JSON.stringify(data));
}

export async function fetchMobileBootstrap(client: AxiosInstance): Promise<MobileBootstrap> {
  const { data } = await client.get<MobileBootstrap>('/field/mobile/bootstrap');
  applyBootstrapSideEffects(data);
  await cacheBootstrap(data);
  return data;
}
