import type { AgendaTab } from './agenda';
import type { VisitListItem } from './components/VisitCard';

/** Evita duplicar a “próxima visita” no hero e na lista. */
export function visitsForAgendaList(
  visits: VisitListItem[],
  options: {
    tab: AgendaTab;
    heroNextVisit: VisitListItem | null;
    showHeroNext: boolean;
    editingOrder?: boolean;
  },
): VisitListItem[] {
  const { tab, heroNextVisit, showHeroNext, editingOrder } = options;
  if (editingOrder || tab !== 'scheduled' || !showHeroNext || !heroNextVisit) {
    return visits;
  }
  return visits.filter((visit) => visit.id !== heroNextVisit.id);
}

/** Badge “PRÓXIMA” só na lista quando o hero não mostra a próxima visita. */
export function shouldHighlightNextVisitInList(options: {
  tab: AgendaTab;
  editingOrder?: boolean;
  showHeroNext: boolean;
  heroNextVisit: VisitListItem | null;
}): boolean {
  const { tab, editingOrder, showHeroNext, heroNextVisit } = options;
  if (tab !== 'scheduled' || editingOrder) {
    return false;
  }
  if (showHeroNext && heroNextVisit) {
    return false;
  }
  return true;
}
