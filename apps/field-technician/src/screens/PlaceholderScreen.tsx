import { Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';

type Props = { title: string; message: string };

export function PlaceholderScreen({ title, message }: Props) {
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.background }}>
      <View style={{ padding: spacing.md }}>
        <Text style={typography.title}>{title}</Text>
      </View>
      <EmptyState title="Em breve" message={message} />
    </SafeAreaView>
  );
}
