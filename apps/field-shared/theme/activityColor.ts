import { colors } from './tokens';

const TOKEN_TO_HEX: Record<string, string> = {
  gray: '#6B7280',
  grey: '#6B7280',
  red: '#EF4444',
  orange: '#F97316',
  amber: '#F59E0B',
  yellow: '#EAB308',
  green: '#22C55E',
  emerald: '#10B981',
  teal: '#14B8A6',
  cyan: '#06B6D4',
  blue: '#3B82F6',
  indigo: '#6366F1',
  violet: '#8B5CF6',
  purple: '#A855F7',
  pink: '#EC4899',
  slate: '#0F172A',
};

export function resolveActivityColor(value?: string | null, fallback: string = colors.primary): string {
  const raw = String(value ?? '').trim();
  if (!raw) {
    return fallback;
  }
  if (/^#[0-9A-Fa-f]{6}$/.test(raw)) {
    return raw.toUpperCase();
  }
  if (/^#[0-9A-Fa-f]{3}$/.test(raw)) {
    return `#${raw[1]}${raw[1]}${raw[2]}${raw[2]}${raw[3]}${raw[3]}`.toUpperCase();
  }
  return TOKEN_TO_HEX[raw.toLowerCase()] ?? fallback;
}

export function withHexAlpha(hex: string, alpha: string): string {
  const resolved = resolveActivityColor(hex);
  if (!/^#[0-9A-Fa-f]{6}$/.test(resolved)) {
    return hex;
  }
  return `${resolved}${alpha}`;
}

export function isLightHex(hex: string): boolean {
  const resolved = resolveActivityColor(hex);
  const n = resolved.replace('#', '');
  if (n.length !== 6) {
    return false;
  }
  const r = parseInt(n.slice(0, 2), 16);
  const g = parseInt(n.slice(2, 4), 16);
  const b = parseInt(n.slice(4, 6), 16);
  return (r * 299 + g * 587 + b * 114) / 1000 > 160;
}
