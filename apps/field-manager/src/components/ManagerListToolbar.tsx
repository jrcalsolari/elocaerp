import type { ReactNode } from 'react';
import { View } from 'react-native';
import { SearchField } from '../../../field-shared/components/SearchField';
import { spacing } from '../../../field-shared/theme/tokens';

type Props = {
  search: string;
  onSearchChange: (value: string) => void;
  placeholder?: string;
  onSubmitSearch?: () => void;
  filters?: ReactNode;
};

export function ManagerListToolbar({ search, onSearchChange, placeholder = 'Buscar por nome, número ou documento…', onSubmitSearch, filters }: Props) {
  return (
    <View style={{ paddingHorizontal: spacing.md, paddingBottom: spacing.sm }}>
      <SearchField value={search} onChangeText={onSearchChange} placeholder={placeholder} onSubmitEditing={onSubmitSearch} />
      {filters}
    </View>
  );
}
