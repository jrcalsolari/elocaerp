const DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/;
const LOCAL_DATE_TIME =
  /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?$/;

function hasExplicitTimeZone(value: string): boolean {
  return /(?:Z|[+-]\d{2}:\d{2})$/i.test(value.trim());
}

/**
 * Parses API date/datetime strings for display in the device timezone.
 * Date-only values (YYYY-MM-DD) are calendar dates — not UTC midnight — to avoid day shift.
 */
export function parseAppDateTime(value: unknown): Date | null {
  if (value === null || value === undefined || value === '') {
    return null;
  }

  const trimmed = String(value).trim();
  if (!trimmed) {
    return null;
  }

  const dateOnly = DATE_ONLY.exec(trimmed);
  if (dateOnly) {
    const year = Number(dateOnly[1]);
    const month = Number(dateOnly[2]);
    const day = Number(dateOnly[3]);
    return new Date(year, month - 1, day, 12, 0, 0, 0);
  }

  const normalized = trimmed.replace(' ', 'T');
  if (!hasExplicitTimeZone(normalized)) {
    const local = LOCAL_DATE_TIME.exec(normalized);
    if (local) {
      return new Date(
        Number(local[1]),
        Number(local[2]) - 1,
        Number(local[3]),
        Number(local[4]),
        Number(local[5]),
        Number(local[6] ?? 0),
        0,
      );
    }
  }

  const parsed = new Date(trimmed);
  if (Number.isNaN(parsed.getTime())) {
    return null;
  }

  return parsed;
}
