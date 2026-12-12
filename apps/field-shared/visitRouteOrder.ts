import type { VisitListItem } from './components/VisitCard';

export function sortVisitsForRoute<T extends Pick<VisitListItem, 'sequence' | 'scheduled_at'>>(
  visits: T[],
): T[] {
  return [...visits].sort((a, b) => {
    const seqA = a.sequence ?? Number.MAX_SAFE_INTEGER;
    const seqB = b.sequence ?? Number.MAX_SAFE_INTEGER;
    if (seqA !== seqB) {
      return seqA - seqB;
    }
    const ta = a.scheduled_at ? new Date(a.scheduled_at).getTime() : 0;
    const tb = b.scheduled_at ? new Date(b.scheduled_at).getTime() : 0;
    return ta - tb;
  });
}

export function stopNumberForVisit(visit: Pick<VisitListItem, 'sequence'>, fallbackIndex: number): number {
  return visit.sequence ?? fallbackIndex + 1;
}
