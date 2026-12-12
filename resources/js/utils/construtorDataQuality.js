const DEFAULT_OTHER_LABEL = 'Outros';

export function safeLabel(value, fallback = 'Sem categoria') {
  if (typeof value === 'string') {
    const cleaned = value.trim();
    if (cleaned !== '') {
      return cleaned;
    }
  }

  if (typeof value === 'number' && Number.isFinite(value)) {
    return String(value);
  }

  return fallback;
}

function numericAmount(value) {
  if (typeof value === 'number') {
    return Number.isFinite(value) ? value : null;
  }

  if (typeof value === 'string' && value.trim() !== '') {
    // API v1 devolve decimal como string ("1234.56"); aceita também "1.234,56".
    const normalized = value.includes(',')
      ? value.replace(/\./g, '').replace(',', '.')
      : value;
    const parsed = Number(normalized);

    return Number.isFinite(parsed) ? parsed : null;
  }

  return null;
}

export function topNWithOthers(items, take = 8, otherLabel = DEFAULT_OTHER_LABEL) {
  const sorted = [...(items ?? [])]
    .map((item) => {
      const value = numericAmount(item?.value);

      if (value === null) {
        return null;
      }

      return {
        ...item,
        label: safeLabel(item?.label, 'Sem categoria'),
        value,
      };
    })
    .filter(Boolean)
    .sort((left, right) => (right.value ?? 0) - (left.value ?? 0));

  if (sorted.length <= take) {
    return sorted;
  }

  const head = sorted.slice(0, take);
  const tail = sorted.slice(take);
  const othersValue = tail.reduce((sum, item) => sum + (item.value ?? 0), 0);

  if (othersValue <= 0) {
    return head;
  }

  return [
    ...head,
    { label: otherLabel, value: othersValue },
  ];
}

export function groupByPeriod(rows, getDate, getValue, granularity = 'month') {
  const buckets = new Map();

  for (const row of rows ?? []) {
    const dateValue = getDate(row);
    const timestamp = Date.parse(String(dateValue ?? ''));
    if (Number.isNaN(timestamp)) {
      continue;
    }

    const date = new Date(timestamp);
    const key = bucketKey(date, granularity);
    const amount = numericAmount(getValue(row));
    if (amount === null) {
      continue;
    }

    const current = buckets.get(key) ?? 0;
    buckets.set(key, current + amount);
  }

  return [...buckets.entries()]
    .sort(([left], [right]) => left.localeCompare(right))
    .map(([label, value]) => ({ label, value }));
}

function bucketKey(date, granularity) {
  const year = date.getUTCFullYear();
  const month = String(date.getUTCMonth() + 1).padStart(2, '0');
  const day = String(date.getUTCDate()).padStart(2, '0');

  if (granularity === 'day') {
    return `${year}-${month}-${day}`;
  }

  if (granularity === 'week') {
    const firstDay = new Date(Date.UTC(date.getUTCFullYear(), 0, 1));
    const dayOfYear = Math.floor((date.getTime() - firstDay.getTime()) / 86400000) + 1;
    const week = String(Math.ceil(dayOfYear / 7)).padStart(2, '0');

    return `${year}-W${week}`;
  }

  return `${year}-${month}`;
}
