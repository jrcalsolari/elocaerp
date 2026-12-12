import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, Text, View } from 'react-native';
import { FieldError } from './TextField';
import { SearchField } from './SearchField';
import { colors, radius, spacing, typography } from '../theme/tokens';

export type LookupOption = {
  id: string;
  label: string;
  hint?: string;
  /** Dado auxiliar (ex.: preço) preservado na seleção. */
  meta?: unknown;
};

type Props = {
  label?: string;
  placeholder?: string;
  value: LookupOption | null;
  onChange: (option: LookupOption | null) => void;
  onSearch: (query: string) => Promise<LookupOption[]>;
  minChars?: number;
  disabled?: boolean;
  error?: string;
};

/** Busca com resultados inline — mesmo padrão do orçamento no app técnico. */
export function LookupSearchField({
  label,
  placeholder = 'Nome, documento ou SKU…',
  value,
  onChange,
  onSearch,
  minChars = 2,
  disabled = false,
  error,
}: Props) {
  const [query, setQuery] = useState(value?.label ?? '');
  const [options, setOptions] = useState<LookupOption[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (value?.label) {
      setQuery(value.label);
    }
  }, [value?.id, value?.label]);

  const runSearch = useCallback(
    async (text: string) => {
      const trimmed = text.trim();
      if (trimmed.length < minChars) {
        setOptions([]);
        return;
      }
      setLoading(true);
      try {
        setOptions(await onSearch(trimmed));
      } finally {
        setLoading(false);
      }
    },
    [minChars, onSearch],
  );

  useEffect(() => {
    if (value && query === value.label) {
      return;
    }
    const handle = setTimeout(() => {
      void runSearch(query);
    }, 300);
    return () => clearTimeout(handle);
  }, [query, runSearch, value]);

  const select = (option: LookupOption) => {
    onChange(option);
    setQuery(option.label);
    setOptions([]);
  };

  const onQueryChange = (text: string) => {
    setQuery(text);
    if (value && text !== value.label) {
      onChange(null);
    }
  };

  return (
    <View style={{ marginBottom: spacing.md }}>
      {label ? (
        <Text style={{ ...typography.label, marginBottom: spacing.sm, color: colors.textSecondary }}>{label}</Text>
      ) : null}
      <SearchField
        value={query}
        onChangeText={onQueryChange}
        placeholder={placeholder}
        error={error}
      />
      {value ? (
        <View
          style={{
            alignSelf: 'flex-start',
            marginBottom: spacing.sm,
            paddingHorizontal: 12,
            paddingVertical: 6,
            borderRadius: radius.pill,
            backgroundColor: colors.accentSoft,
            flexDirection: 'row',
            alignItems: 'center',
            gap: spacing.sm,
            maxWidth: '100%',
          }}
        >
          <Text style={{ ...typography.caption, fontWeight: '600', color: colors.primary, flexShrink: 1 }} numberOfLines={2}>
            {value.label}
            {value.hint ? ` · ${value.hint}` : ''}
          </Text>
          {!disabled ? (
            <Pressable
              onPress={() => {
                onChange(null);
                setQuery('');
                setOptions([]);
              }}
              hitSlop={8}
            >
              <Text style={{ ...typography.caption, color: colors.textMuted, fontWeight: '700' }}>×</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
      {loading ? <ActivityIndicator style={{ marginVertical: spacing.sm }} color={colors.primary} /> : null}
      {!value && options.length > 0
        ? options.slice(0, 8).map((option) => (
            <Pressable key={option.id} onPress={() => select(option)} disabled={disabled} style={{ paddingVertical: spacing.sm }}>
              <Text style={typography.subtitle}>{option.label}</Text>
              {option.hint ? (
                <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: 2 }} numberOfLines={1}>
                  {option.hint}
                </Text>
              ) : null}
            </Pressable>
          ))
        : null}
      {!value && !loading && query.trim().length >= minChars && options.length === 0 ? (
        <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: spacing.xs }}>Nenhum resultado.</Text>
      ) : null}
      {label ? null : <FieldError message={error} />}
    </View>
  );
}
