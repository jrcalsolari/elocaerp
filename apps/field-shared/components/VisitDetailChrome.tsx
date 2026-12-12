import { FontAwesome6 } from '@expo/vector-icons';
import type { ReactNode } from 'react';
import { Text, View } from 'react-native';
import Animated, {
  Extrapolation,
  interpolate,
  useAnimatedScrollHandler,
  useAnimatedStyle,
  useSharedValue,
} from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { footerCtaScrollPadding } from '../navigation/floatingTabBarStyles';
import { colors, shadow, spacing, typography } from '../theme/tokens';
import { GlassSurface } from './GlassSurface';
import { PressableScale } from './PressableScale';

const COLLAPSE_START = 20;
const COLLAPSE_END = 88;
const EXPANDED_BODY_HEIGHT = 108;

type Props = {
  title: string;
  subtitle: string;
  accentColor: string;
  onBack: () => void;
  headerTrailing?: ReactNode;
  statusSlot?: ReactNode;
  belowHeader?: ReactNode;
  footer?: ReactNode;
  children: ReactNode;
  scrollPaddingBottom?: number;
};

function HeaderIconButton({ onPress, accessibilityLabel, icon }: { onPress: () => void; accessibilityLabel: string; icon: string }) {
  return (
    <PressableScale
      onPress={onPress}
      accessibilityLabel={accessibilityLabel}
      scaleTo={0.92}
      style={{
        width: 40,
        height: 40,
        borderRadius: 20,
        backgroundColor: colors.surfaceMuted,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <FontAwesome6 name={icon as 'arrow-left'} size={16} color={colors.ink} />
    </PressableScale>
  );
}

export function VisitDetailChrome({
  title,
  subtitle,
  accentColor,
  onBack,
  headerTrailing,
  statusSlot,
  belowHeader,
  footer,
  children,
  scrollPaddingBottom,
}: Props) {
  const insets = useSafeAreaInsets();
  const scrollY = useSharedValue(0);
  const bottomPad = scrollPaddingBottom ?? (footer ? footerCtaScrollPadding : spacing.lg);

  const scrollHandler = useAnimatedScrollHandler({
    onScroll: (event) => {
      scrollY.value = event.contentOffset.y;
    },
  });

  const expandedShellStyle = useAnimatedStyle(() => {
    const height = interpolate(
      scrollY.value,
      [0, COLLAPSE_END],
      [EXPANDED_BODY_HEIGHT + insets.top, insets.top + 52],
      Extrapolation.CLAMP,
    );
    return {
      height,
      opacity: interpolate(scrollY.value, [COLLAPSE_START, COLLAPSE_END], [1, 0], Extrapolation.CLAMP),
      overflow: 'hidden' as const,
    };
  });

  const collapsedBarStyle = useAnimatedStyle(() => ({
    opacity: interpolate(scrollY.value, [COLLAPSE_START + 8, COLLAPSE_END], [0, 1], Extrapolation.CLAMP),
  }));

  return (
    <View style={{ flex: 1, backgroundColor: colors.canvas }}>
      <Animated.View pointerEvents="box-none" style={[{ position: 'absolute', top: 0, left: 0, right: 0, zIndex: 20 }, collapsedBarStyle]}>
        <GlassSurface
          intensity={92}
          borderRadius={20}
          style={{
            paddingTop: insets.top,
            paddingHorizontal: spacing.md,
            paddingBottom: spacing.sm,
            borderBottomLeftRadius: 20,
            borderBottomRightRadius: 20,
            ...shadow.elevated,
          }}
        >
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
            <HeaderIconButton onPress={onBack} accessibilityLabel="Voltar" icon="arrow-left" />
            <View style={{ width: 3, height: 24, borderRadius: 2, backgroundColor: accentColor }} />
            <View style={{ flex: 1, minWidth: 0 }}>
              <Text style={{ ...typography.subtitle, fontSize: 16 }} numberOfLines={1}>
                {title}
              </Text>
              <Text style={{ ...typography.caption, color: colors.textSecondary }} numberOfLines={1}>
                {subtitle}
              </Text>
            </View>
            {headerTrailing}
          </View>
        </GlassSurface>
      </Animated.View>

      <Animated.View
        style={[
          {
            backgroundColor: colors.canvas,
            borderBottomLeftRadius: 20,
            borderBottomRightRadius: 20,
            zIndex: 10,
          },
          expandedShellStyle,
        ]}
      >
        <View
          style={{
            flexDirection: 'row',
            alignItems: 'center',
            justifyContent: 'space-between',
            paddingHorizontal: spacing.md,
            paddingTop: insets.top + spacing.xs,
            paddingBottom: spacing.xs,
          }}
        >
          <HeaderIconButton onPress={onBack} accessibilityLabel="Voltar" icon="arrow-left" />
          {headerTrailing}
        </View>
        <View style={{ paddingHorizontal: spacing.md, paddingBottom: spacing.sm }}>
          <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: spacing.sm, marginBottom: spacing.xs }}>
            <View style={{ width: 4, height: 28, borderRadius: 2, backgroundColor: accentColor, marginTop: 4 }} />
            <View style={{ flex: 1 }}>
              <Text style={{ ...typography.titleLarge, fontSize: 22 }} numberOfLines={2}>
                {title}
              </Text>
              <Text style={{ ...typography.caption, marginTop: 4, color: colors.textSecondary }} numberOfLines={2}>
                {subtitle}
              </Text>
            </View>
          </View>
          {statusSlot}
        </View>
      </Animated.View>

      {belowHeader}

      <Animated.ScrollView
        onScroll={scrollHandler}
        scrollEventThrottle={16}
        keyboardShouldPersistTaps="handled"
        contentContainerStyle={{ padding: spacing.md, paddingBottom: bottomPad }}
        style={{ flex: 1 }}
      >
        {children}
      </Animated.ScrollView>

      {footer}
    </View>
  );
}
