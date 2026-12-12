import { Text, View } from 'react-native';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';

type Props = {
  total: number;
  page: number;
  lastPage: number;
  extra?: string;
};

export function ManagerListMetaBar({ total, page, lastPage, extra }: Props) {
  return (
    <View
      style={{
        flexDirection: 'row',
        justifyContent: 'space-between',
        alignItems: 'center',
        paddingHorizontal: spacing.md,
        paddingBottom: spacing.sm,
      }}
    >
      <Text style={{ ...typography.caption, color: colors.textMuted }}>
        {total} registro{total === 1 ? '' : 's'}
        {lastPage > 1 ? ` · página ${page}/${lastPage}` : ''}
      </Text>
      {extra ? <Text style={{ ...typography.caption, color: colors.primary, fontWeight: '600' }}>{extra}</Text> : null}
    </View>
  );
}
