import { View } from 'react-native';
import { colors, radius } from '../theme/tokens';

export function SheetHandle() {
  return (
    <View style={{ alignItems: 'center', paddingBottom: 12 }}>
      <View
        style={{
          width: 40,
          height: 4,
          borderRadius: radius.pill,
          backgroundColor: colors.border,
        }}
      />
    </View>
  );
}
