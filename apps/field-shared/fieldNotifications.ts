import { visitStatusLabelFromCatalog } from './fieldStatusCatalog';
import { parseAppDateTime } from './parseAppDateTime';

export type FieldNotificationItem = {
  id: string;
  event_key?: string;
  title: string;
  body?: string | null;
  url?: string | null;
  created_at?: string | null;
  unread?: boolean;
};

export function parseFieldDeepLink(url?: string | null): { visitId: string } | null {
  if (!url) {
    return null;
  }
  const match = url.match(/locerp-field:\/\/visit\/([0-9a-z-]+)/i);
  if (!match?.[1]) {
    return null;
  }
  return { visitId: match[1] };
}

/** Traduz situações gravadas em inglês no corpo do alerta (ex.: in_progress). */
export function translateNotificationBody(body?: string | null): string | null | undefined {
  if (!body) {
    return body;
  }
  return body.replace(/Situação:\s*([a-z_]+)/gi, (_match, status: string) => {
    return `Situação: ${visitStatusLabelFromCatalog(status)}`;
  });
}

export function formatNotificationWhen(iso?: string | null): string {
  if (!iso) {
    return '';
  }
  const date = parseAppDateTime(iso);
  if (!date) {
    return '';
  }
  const now = Date.now();
  const diffMs = now - date.getTime();
  const minutes = Math.floor(diffMs / 60000);
  if (minutes < 1) {
    return 'Agora';
  }
  if (minutes < 60) {
    return `${minutes} min atrás`;
  }
  const hours = Math.floor(minutes / 60);
  if (hours < 24) {
    return `${hours} h atrás`;
  }
  return date.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
}

/** Agrupamento premium da inbox (Hoje, Ontem, …). */
export function notificationDaySectionLabel(iso?: string | null): string {
  if (!iso) {
    return 'Anteriores';
  }
  const date = parseAppDateTime(iso);
  if (!date) {
    return 'Anteriores';
  }
  const startOfToday = new Date();
  startOfToday.setHours(0, 0, 0, 0);
  const startOfDay = new Date(date);
  startOfDay.setHours(0, 0, 0, 0);
  const diffDays = Math.floor((startOfToday.getTime() - startOfDay.getTime()) / 86400000);
  if (diffDays === 0) {
    return 'Hoje';
  }
  if (diffDays === 1) {
    return 'Ontem';
  }
  if (diffDays < 7) {
    return 'Esta semana';
  }
  return date.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });
}

export function groupNotificationsByDay(items: FieldNotificationItem[]): { title: string; data: FieldNotificationItem[] }[] {
  const order: string[] = [];
  const buckets = new Map<string, FieldNotificationItem[]>();
  for (const item of items) {
    const title = notificationDaySectionLabel(item.created_at);
    if (!buckets.has(title)) {
      buckets.set(title, []);
      order.push(title);
    }
    buckets.get(title)!.push(item);
  }
  return order.map((title) => ({ title, data: buckets.get(title)! }));
}
