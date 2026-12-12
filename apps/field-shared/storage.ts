import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';

// O token de API (bearer, de longa duração) vai no SecureStore (Keychain/Keystore) —
// não em AsyncStorage, que é texto puro em disco. Só o e-mail da última sessão (não
// sensível) fica em AsyncStorage, como ponteiro para achar a chave certa no SecureStore.
const AUTH_INDEX_KEY = 'locerp-field-auth-index';
const QUEUE_PREFIX = 'locerp-field-sync-queue:';

export type StoredAuth = {
  token: string;
  email: string;
};

function normalizeEmail(email: string): string {
  return email.trim().toLowerCase();
}

// SecureStore só aceita chaves em [A-Za-z0-9.\-_].
function secureAuthKey(email: string): string {
  return `locerp_field_auth_${normalizeEmail(email).replace(/[^a-zA-Z0-9._-]/g, '_')}`;
}

export async function loadStoredAuth(emailHint?: string): Promise<StoredAuth | null> {
  const email = emailHint ? normalizeEmail(emailHint) : await AsyncStorage.getItem(AUTH_INDEX_KEY);

  if (!email) {
    return null;
  }

  const token = await SecureStore.getItemAsync(secureAuthKey(email));

  return token ? { token, email } : null;
}

export async function saveStoredAuth(auth: StoredAuth): Promise<void> {
  const email = normalizeEmail(auth.email);
  await SecureStore.setItemAsync(secureAuthKey(email), auth.token);
  await AsyncStorage.setItem(AUTH_INDEX_KEY, email);
}

export async function clearStoredAuth(email: string): Promise<void> {
  const normalized = normalizeEmail(email);
  await SecureStore.deleteItemAsync(secureAuthKey(normalized));

  const current = await AsyncStorage.getItem(AUTH_INDEX_KEY);
  if (current === normalized) {
    await AsyncStorage.removeItem(AUTH_INDEX_KEY);
  }
}

export type SyncOperationKind =
  | 'transition'
  | 'pending'
  | 'expense'
  | 'attachment'
  | 'comment'
  | 'form_submit'
  | 'sign'
  | 'order_line'
  | 'geofence';

export type SyncOperation =
  | { kind?: 'transition'; op_id?: string; id: string; status: string; context?: Record<string, unknown> }
  | { kind: 'pending'; op_id?: string; payload: { field_visit_id: string; title: string; description?: string } }
  | {
      kind: 'expense';
      op_id?: string;
      payload: {
        field_visit_id: string;
        amount: number;
        description?: string;
        receipt_image?: string;
      };
    }
  | {
      kind: 'attachment';
      op_id?: string;
      payload: {
        field_visit_id: string;
        image_data: string;
        caption?: string;
      };
    }
  | { kind: 'comment'; op_id?: string; payload: { field_visit_id: string; body: string } }
  | {
      kind: 'form_submit';
      op_id?: string;
      payload: { field_visit_id: string; field_form_template_id: string; answers: Record<string, unknown> };
    }
  | {
      kind: 'sign';
      op_id?: string;
      payload: { field_visit_id: string; customer_signature: string; signer_name?: string };
    }
  | {
      kind: 'order_line';
      op_id?: string;
      payload: Record<string, unknown> & { field_visit_id: string };
    }
  | {
      kind: 'geofence';
      op_id?: string;
      payload: {
        field_visit_id: string;
        event: 'entry' | 'exit';
        latitude?: number;
        longitude?: number;
        recorded_at?: string;
      };
    };

/**
 * Client-generated idempotency key for an offline-queued operation, so a lost
 * server response (and the client's consequent retry) doesn't double-apply it.
 */
export function generateOpId(): string {
  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

const OFFLINE_PREFIX = 'locerp-field-offline-mode:';

export async function loadOfflineMode(email: string): Promise<boolean> {
  const raw = await AsyncStorage.getItem(`${OFFLINE_PREFIX}${normalizeEmail(email)}`);
  return raw === '1';
}

export async function saveOfflineMode(email: string, enabled: boolean): Promise<void> {
  await AsyncStorage.setItem(`${OFFLINE_PREFIX}${normalizeEmail(email)}`, enabled ? '1' : '0');
}

export function syncOperationLabel(op: SyncOperation): string {
  if (op.kind === 'pending') {
    return `Pendência: ${op.payload.title}`;
  }
  if (op.kind === 'expense') {
    return `Despesa R$ ${op.payload.amount.toFixed(2)}`;
  }
  if (op.kind === 'attachment') {
    return `Foto da visita${op.payload.caption ? `: ${op.payload.caption}` : ''}`;
  }
  if (op.kind === 'comment') {
    return `Comentário: ${op.payload.body.slice(0, 40)}`;
  }
  if (op.kind === 'form_submit') {
    return 'Formulário offline';
  }
  if (op.kind === 'sign') {
    return 'Assinatura offline';
  }
  if (op.kind === 'order_line') {
    return 'Linha da O.S. offline';
  }
  if (op.kind === 'geofence') {
    return `Geofence ${op.payload.event}`;
  }
  return `Transição visita · ${op.status}`;
}

export async function readSyncQueue(email: string): Promise<SyncOperation[]> {
  try {
    const raw = await AsyncStorage.getItem(`${QUEUE_PREFIX}${normalizeEmail(email)}`);
    if (!raw) {
      return [];
    }
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

export async function writeSyncQueue(email: string, ops: SyncOperation[]): Promise<void> {
  await AsyncStorage.setItem(`${QUEUE_PREFIX}${normalizeEmail(email)}`, JSON.stringify(ops));
}
