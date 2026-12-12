export type AgendaTab = 'scheduled' | 'impeded' | 'completed';

export const agendaTabLabels: Record<AgendaTab, string> = {
  scheduled: 'Agendada',
  impeded: 'Impedida',
  completed: 'Concluída',
};

export function formatAgendaDayLabel(isoDate: string, reference = new Date()): string {
  const [y, m, d] = isoDate.split('-').map(Number);
  const date = new Date(y, m - 1, d);
  const ref = new Date(reference.getFullYear(), reference.getMonth(), reference.getDate());
  const diff = Math.round((date.getTime() - ref.getTime()) / 86400000);
  if (diff === 0) {
    return 'Hoje';
  }
  if (diff === -1) {
    return 'Ontem';
  }
  if (diff === 1) {
    return 'Amanhã';
  }
  return date.toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short' });
}

export function shiftIsoDate(isoDate: string, days: number): string {
  const [y, m, d] = isoDate.split('-').map(Number);
  const date = new Date(y, m - 1, d);
  date.setDate(date.getDate() + days);
  const yy = date.getFullYear();
  const mm = String(date.getMonth() + 1).padStart(2, '0');
  const dd = String(date.getDate()).padStart(2, '0');
  return `${yy}-${mm}-${dd}`;
}

export function todayIsoDate(): string {
  const now = new Date();
  const mm = String(now.getMonth() + 1).padStart(2, '0');
  const dd = String(now.getDate()).padStart(2, '0');
  return `${now.getFullYear()}-${mm}-${dd}`;
}

export type WeekDayItem = {
  isoDate: string;
  weekdayShort: string;
  dayNumber: string;
  isToday: boolean;
};

/** Sete dias centrados no isoDate selecionado (±3). */
export function weekStripAround(isoDate: string): WeekDayItem[] {
  const today = todayIsoDate();
  const items: WeekDayItem[] = [];
  for (let offset = -3; offset <= 3; offset += 1) {
    const iso = shiftIsoDate(isoDate, offset);
    const [y, m, d] = iso.split('-').map(Number);
    const date = new Date(y, m - 1, d);
    items.push({
      isoDate: iso,
      weekdayShort: date.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', ''),
      dayNumber: String(d).padStart(2, '0'),
      isToday: iso === today,
    });
  }
  return items;
}

export function greetingForTime(reference = new Date()): string {
  const hour = reference.getHours();
  if (hour < 12) {
    return 'Bom dia';
  }
  if (hour < 18) {
    return 'Boa tarde';
  }
  return 'Boa noite';
}

export function firstNameFromDisplay(name: string): string {
  const trimmed = name.trim();
  if (!trimmed) {
    return '';
  }
  return trimmed.split(/\s+/)[0] ?? trimmed;
}
