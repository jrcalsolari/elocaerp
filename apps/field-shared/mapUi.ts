import { parseAppDateTime } from './parseAppDateTime';

export function formatRoadDistance(meters: number): string {
  if (!Number.isFinite(meters) || meters <= 0) {
    return '0 km';
  }
  if (meters >= 1000) {
    return `${(meters / 1000).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} km`;
  }
  return `${Math.round(meters)} m`;
}

export function formatRoadDuration(seconds: number): string {
  const mins = Math.max(1, Math.round(seconds / 60));
  if (mins < 60) {
    return `${mins} min`;
  }
  const hours = Math.floor(mins / 60);
  const rest = mins % 60;
  return rest > 0 ? `${hours} h ${rest} min` : `${hours} h`;
}

export function formatVisitMapTime(scheduledAt?: string | null): string {
  const d = parseAppDateTime(scheduledAt);
  if (!d) {
    return '—';
  }
  return d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}
