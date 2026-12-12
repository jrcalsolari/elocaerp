import { normalizeStatusKey, visitStatusLabelFromCatalog } from './fieldStatusCatalog';
import { parseAppDateTime } from './parseAppDateTime';

export function visitStatusLabel(status: string, labels?: Record<string, string>): string {
  const key = normalizeStatusKey(status);
  if (!key) {
    return '—';
  }
  return labels?.[key] ?? labels?.[status] ?? visitStatusLabelFromCatalog(key);
}

export function formatBrl(amount: number): string {
  return amount.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function formatScheduled(value?: string | null): string {
  if (!value) {
    return 'Sem agendamento';
  }
  const date = parseAppDateTime(value);
  if (!date) {
    return value;
  }
  return date.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}

export function formatScheduledTime(value?: string | null): string {
  const date = parseAppDateTime(value);
  if (!date) {
    return '—';
  }
  return date.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

const TRANSITION_CTA: Record<string, string> = {
  en_route: 'Iniciar deslocamento',
  in_progress: 'Cheguei — iniciar atendimento',
  completed: 'Concluir atividade',
  impeded: 'Registrar impedimento',
  paused: 'Pausar atendimento',
  scheduled: 'Reagendar situação',
  cancelled: 'Cancelar visita',
};

export function transitionCtaLabel(status: string, labels?: Record<string, string>): string {
  return TRANSITION_CTA[status] ?? labels?.[status] ?? visitStatusLabel(status, labels);
}

export type TransitionButtonVariant = 'primary' | 'secondary' | 'success' | 'warning' | 'danger' | 'ghost';

/** Cor semântica do CTA por situação de transição. */
/** Ícone FontAwesome6 alinhado à transição (CTA footer / sheets). */
export function transitionButtonIcon(status: string): string {
  switch (status) {
    case 'en_route':
      return 'car-side';
    case 'in_progress':
      return 'location-dot';
    case 'completed':
      return 'circle-check';
    case 'impeded':
      return 'triangle-exclamation';
    case 'cancelled':
      return 'ban';
    case 'paused':
      return 'pause';
    default:
      return 'arrow-right';
  }
}

export function transitionButtonVariant(status: string): TransitionButtonVariant {
  switch (status) {
    case 'completed':
      return 'success';
    case 'impeded':
    case 'cancelled':
      return 'danger';
    case 'en_route':
      return 'warning';
    case 'in_progress':
      return 'primary';
    case 'paused':
      return 'warning';
    default:
      return 'secondary';
  }
}

export function haversineMeters(
  a: { latitude: number; longitude: number },
  b: { latitude: number; longitude: number },
): number {
  const toRad = (deg: number) => (deg * Math.PI) / 180;
  const R = 6371000;
  const dLat = toRad(b.latitude - a.latitude);
  const dLon = toRad(b.longitude - a.longitude);
  const lat1 = toRad(a.latitude);
  const lat2 = toRad(b.latitude);
  const h =
    Math.sin(dLat / 2) ** 2 +
    Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLon / 2) ** 2;
  return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
}

export function formatAddress(address?: {
  street?: string | null;
  number?: string | null;
  district?: string | null;
  city?: string | null;
} | null): string {
  if (!address) {
    return 'Endereço não informado';
  }
  const parts = [
    [address.street, address.number].filter(Boolean).join(', '),
    address.district,
    address.city,
  ].filter(Boolean);
  return parts.length > 0 ? parts.join(' · ') : 'Endereço não informado';
}

/** PNG 1×1 mínimo aceito pela API (smoke / confirmação toque). */
export const DEMO_SIGNATURE_DATA_URL =
  'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
