import { parseAppDateTime } from './parseAppDateTime';

export function recordText(value: unknown, fallback = '—'): string {
  if (value === null || value === undefined || value === '') {
    return fallback;
  }
  return String(value);
}

export function formatRecordMoney(value: unknown): string {
  const amount = Number(value ?? 0);
  if (Number.isNaN(amount)) {
    return '—';
  }
  return amount.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function formatRecordDate(value: unknown, options?: { withTime?: boolean }): string {
  const date = parseAppDateTime(value);
  if (!date) {
    if (value === null || value === undefined || value === '') {
      return '—';
    }
    return String(value);
  }
  if (options?.withTime) {
    return date.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
  }
  return date.toLocaleDateString('pt-BR');
}

export function formatRecordDocument(value: unknown): string {
  const raw = recordText(value, '');
  if (!raw) {
    return '—';
  }
  const digits = raw.replace(/\D/g, '');
  if (digits.length === 11) {
    return digits.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
  }
  if (digits.length === 14) {
    return digits.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
  }
  return raw;
}
