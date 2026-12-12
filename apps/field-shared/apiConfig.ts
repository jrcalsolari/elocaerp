import { Platform } from 'react-native';

/** Domínio do tenant (Host HTTP) quando a URL da API usa IP ou adb reverse. */
export const TENANT_HOST = process.env.EXPO_PUBLIC_TENANT_HOST ?? 'demo.localhost';

function defaultApiBase(): string {
  if (process.env.EXPO_PUBLIC_API_URL) {
    return process.env.EXPO_PUBLIC_API_URL.replace(/\/$/, '');
  }

  if (Platform.OS === 'android') {
    return 'http://10.0.2.2/api/v1';
  }

  return `http://${TENANT_HOST}/api/v1`;
}

export const API_BASE = defaultApiBase();

function apiHostname(): string | null {
  try {
    return new URL(API_BASE).hostname;
  } catch {
    return null;
  }
}

function isIpHost(hostname: string): boolean {
  return /^\d{1,3}(\.\d{1,3}){3}$/.test(hostname);
}

/** IP, localhost ou túnel (ngrok): o Host HTTP não é o domínio do tenant. */
export function needsTenantHostHeader(): boolean {
  const hostname = apiHostname();

  return hostname !== null && hostname !== TENANT_HOST;
}

/** Só o Laravel direto aceita Host forçado. O ngrok troca esse header. */
function canOverrideHostHeader(hostname: string): boolean {
  return hostname === '10.0.2.2'
    || hostname === '127.0.0.1'
    || hostname === 'localhost'
    || isIpHost(hostname);
}

/** Identifica o cliente mobile (`technician` | `manager`) para regras de transição na API. */
export const FIELD_APP_HEADER = 'X-LocERP-Field-App';

/** Tenant quando a API é `localhost` / emulador (Host HTTP não pode ser forjado no browser). */
export const TENANT_DOMAIN_HEADER = 'X-LocERP-Tenant-Host';

export function technicianApiHeaders(extra: Record<string, string> = {}): Record<string, string> {
  return defaultApiHeaders({ [FIELD_APP_HEADER]: 'technician', ...extra });
}

export function managerApiHeaders(extra: Record<string, string> = {}): Record<string, string> {
  return defaultApiHeaders({ [FIELD_APP_HEADER]: 'manager', ...extra });
}

export function defaultApiHeaders(extra: Record<string, string> = {}): Record<string, string> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...extra,
  };

  const hostname = apiHostname();

  if (hostname !== null && needsTenantHostHeader()) {
    headers[TENANT_DOMAIN_HEADER] = TENANT_HOST;

    if (Platform.OS !== 'web' && canOverrideHostHeader(hostname)) {
      headers.Host = TENANT_HOST;
    }

    if (hostname.includes('ngrok')) {
      headers['ngrok-skip-browser-warning'] = 'true';
    }
  }

  return headers;
}
