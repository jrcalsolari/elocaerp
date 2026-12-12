import type { ReactNode } from 'react';
import { ScrollView, Text, View, type ViewStyle } from 'react-native';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';

export type ScreenScaffoldVariant = 'plain' | 'technician' | 'managerNavy';

type Props = {
  variant?: ScreenScaffoldVariant;
  title?: string;
  subtitle?: string;
  headerExtra?: ReactNode;
  footer?: ReactNode;
  scroll?: boolean;
  centerContent?: boolean;
  children: ReactNode;
  contentStyle?: ViewStyle;
};

export function ScreenScaffold({
  variant = 'plain',
  title,
  subtitle,
  headerExtra,
  footer,
  scroll = true,
  centerContent = false,
  children,
  contentStyle,
}: Props) {
  const insets = useSafeAreaInsets();
  const isManager = variant === 'managerNavy';
  const headerBg = isManager ? colors.ink : colors.canvas;
  const headerFg = isManager ? '#FFFFFF' : colors.text;
  const showHeader = Boolean(title || subtitle || headerExtra);

  const body = (
    <View
      style={[
        {
          flex: 1,
          paddingHorizontal: spacing.md,
          paddingTop: showHeader ? spacing.sm : spacing.md,
          justifyContent: centerContent ? 'center' : 'flex-start',
        },
        contentStyle,
      ]}
    >
      {children}
    </View>
  );

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.canvas }} edges={['left', 'right']}>
      {showHeader ? (
        <View
          style={{
            backgroundColor: headerBg,
            paddingHorizontal: spacing.md,
            paddingBottom: spacing.sm,
            paddingTop: isManager ? spacing.sm : spacing.xs,
            borderBottomLeftRadius: isManager ? radius.xl : 0,
            borderBottomRightRadius: isManager ? radius.xl : 0,
            marginBottom: isManager ? spacing.sm : 0,
            ...(isManager ? shadow.elevated : {}),
          }}
        >
          {title ? (
            <Text style={{ ...typography.title, color: headerFg }} numberOfLines={2}>
              {title}
            </Text>
          ) : null}
          {subtitle ? (
            <Text
              style={{
                ...typography.caption,
                color: isManager ? 'rgba(255,255,255,0.75)' : colors.textSecondary,
                marginTop: 4,
              }}
            >
              {subtitle}
            </Text>
          ) : null}
          {headerExtra}
        </View>
      ) : null}

      {scroll ? (
        <ScrollView
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={centerContent ? { flexGrow: 1, justifyContent: 'center' } : { paddingBottom: spacing.lg }}
          style={{ flex: 1 }}
        >
          {body}
        </ScrollView>
      ) : (
        body
      )}

      {footer ? (
        <View style={[shadow.footer, { paddingBottom: Math.max(insets.bottom, spacing.sm), backgroundColor: colors.surface }]}>
          {footer}
        </View>
      ) : null}
    </SafeAreaView>
  );
}
