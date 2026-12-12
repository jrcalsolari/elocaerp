import { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import { HorizontalPickerChips } from '../../../field-shared/components/HorizontalPickerChips';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';

type Props = {
  value: string;
  onChange: (branchId: string) => void;
  disabled?: boolean;
};

export function ManagerBranchPicker({ value, onChange, disabled }: Props) {
  const { loadBranches } = useManagerSession();
  const [branches, setBranches] = useState<{ id: string; name: string }[]>([]);

  useEffect(() => {
    void loadBranches().then((rows) => {
      setBranches(rows);
      if (!value && rows[0]) {
        onChange(rows[0].id);
      }
    });
  }, [loadBranches]);

  if (branches.length === 0) {
    return null;
  }

  return (
    <View style={{ marginBottom: spacing.sm }}>
      <Text style={{ ...typography.label, marginBottom: spacing.sm, color: colors.textSecondary }}>Filial</Text>
      <HorizontalPickerChips
        items={branches.map((b) => ({ id: b.id, label: b.name }))}
        selectedId={value || branches[0]?.id}
        onSelect={(id) => {
          if (!disabled) {
            onChange(id);
          }
        }}
      />
    </View>
  );
}
