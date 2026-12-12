import { colors } from './tokens';

/** Pastéis elegantes — chips e faixas de status. */
export const visitStatusColors: Record<string, { bg: string; text: string; accent: string }> = {
  pending: { bg: '#F1F5F9', text: '#475569', accent: '#94A3B8' },
  scheduled: { bg: '#E8EEFC', text: '#1E40AF', accent: '#3B82F6' },
  en_route: { bg: '#EDE9FE', text: '#5B21B6', accent: '#8B5CF6' },
  in_progress: { bg: '#DCFCE7', text: '#166534', accent: '#22C55E' },
  paused: { bg: '#FEF3C7', text: '#92400E', accent: '#F59E0B' },
  completed: { bg: '#D1FAE5', text: '#047857', accent: '#10B981' },
  impeded: { bg: '#FCE7F3', text: '#9D174D', accent: '#EC4899' },
  cancelled: { bg: '#FEE2E2', text: '#991B1B', accent: '#EF4444' },
};

export function statusColor(status: string): { bg: string; text: string; accent: string } {
  const fallback = { bg: colors.surfaceMuted, text: colors.textSecondary, accent: colors.border };
  const found = visitStatusColors[status];
  if (!found) {
    return fallback;
  }
  return found;
}
