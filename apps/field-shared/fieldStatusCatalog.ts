/** Catálogos de situação vindos do bootstrap (status_definitions do tenant). */

export type FieldStatusCatalogKey = 'field_visit' | 'field_pending' | 'field_expense';

const DEFAULT_VISIT_LABELS: Record<string, string> = {
  pending: 'Pendente',
  scheduled: 'Agendada',
  en_route: 'Em deslocamento',
  in_progress: 'Em andamento',
  paused: 'Pausada',
  completed: 'Concluída',
  impeded: 'Impedida',
  cancelled: 'Cancelada',
};

const DEFAULT_PENDING_LABELS: Record<string, string> = {
  open: 'Aberta',
  in_progress: 'Em tratativa',
  resolved: 'Resolvida',
  cancelled: 'Cancelada',
};

const DEFAULT_EXPENSE_LABELS: Record<string, string> = {
  draft: 'Rascunho',
  submitted: 'Enviada',
  approved: 'Aprovada',
  rejected: 'Rejeitada',
};

const catalogs: Record<FieldStatusCatalogKey, Record<string, string>> = {
  field_visit: { ...DEFAULT_VISIT_LABELS },
  field_pending: { ...DEFAULT_PENDING_LABELS },
  field_expense: { ...DEFAULT_EXPENSE_LABELS },
};

export function normalizeStatusKey(status: string | null | undefined): string {
  return String(status ?? '')
    .trim()
    .toLowerCase();
}

export function applyFieldStatusCatalogs(
  incoming?: Partial<Record<FieldStatusCatalogKey | string, Record<string, string>>>,
): void {
  if (!incoming) {
    return;
  }
  for (const key of Object.keys(catalogs) as FieldStatusCatalogKey[]) {
    const labels = incoming[key];
    if (labels && typeof labels === 'object') {
      catalogs[key] = { ...catalogs[key], ...labels };
    }
  }
}

export function resetFieldStatusCatalogs(): void {
  catalogs.field_visit = { ...DEFAULT_VISIT_LABELS };
  catalogs.field_pending = { ...DEFAULT_PENDING_LABELS };
  catalogs.field_expense = { ...DEFAULT_EXPENSE_LABELS };
}

function labelFromCatalog(catalog: FieldStatusCatalogKey, status: string, override?: Record<string, string>): string {
  const key = normalizeStatusKey(status);
  if (!key) {
    return '—';
  }
  return override?.[key] ?? catalogs[catalog][key] ?? catalogs[catalog][status] ?? status;
}

export function visitStatusLabelFromCatalog(status: string, override?: Record<string, string>): string {
  return labelFromCatalog('field_visit', status, override);
}

export function fieldPendingStatusLabel(status: string, override?: Record<string, string>): string {
  return labelFromCatalog('field_pending', status, override);
}

export function fieldExpenseStatusLabel(status: string, override?: Record<string, string>): string {
  return labelFromCatalog('field_expense', status, override);
}

/** Número já vem como "OS-11" no tenant. Não repetir o prefixo. */
export function serviceOrderLabel(number?: string | null): string {
  const value = number?.trim() ?? '';
  if (!value) {
    return 'O.S. —';
  }
  if (/^o\.?\s?s\b/i.test(value)) {
    return value;
  }

  return `O.S. ${value}`;
}
