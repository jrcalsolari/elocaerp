import type { BottomTabBarProps } from '@react-navigation/bottom-tabs';
import { Platform, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, spacing, typography } from '../theme/tokens';
import { PressableScale } from './PressableScale';

type Props = BottomTabBarProps & {
  accent: string;
};

export function FloatingTabBar({ state, descriptors, navigation, accent }: Props) {
  const insets = useSafeAreaInsets();
  const haptics = useFieldHaptics();

  return (
    <View
      style={{
        backgroundColor: colors.surface,
        borderTopWidth: 1,
        borderTopColor: colors.border,
        paddingTop: spacing.xs,
        paddingBottom: Math.max(insets.bottom, spacing.sm),
        paddingHorizontal: spacing.xs,
      }}
    >
        <View style={{ flexDirection: 'row', alignItems: 'center' }}>
          {state.routes.map((route, index) => {
            const { options } = descriptors[route.key];
            const label =
              options.tabBarLabel !== undefined
                ? options.tabBarLabel
                : options.title !== undefined
                  ? options.title
                  : route.name;

            const isFocused = state.index === index;
            const color = isFocused ? accent : colors.textMuted;

            const onPress = () => {
              const event = navigation.emit({
                type: 'tabPress',
                target: route.key,
                canPreventDefault: true,
              });
              if (!isFocused && !event.defaultPrevented) {
                void haptics.lightImpact();
                navigation.navigate(route.name, route.params);
              }
            };

            const onLongPress = () => {
              navigation.emit({
                type: 'tabLongPress',
                target: route.key,
              });
            };

            const icon = options.tabBarIcon?.({ focused: isFocused, color, size: 22 });

            return (
              <PressableScale
                key={route.key}
                accessibilityRole="button"
                accessibilityState={isFocused ? { selected: true } : {}}
                accessibilityLabel={options.tabBarAccessibilityLabel}
                onPress={onPress}
                onLongPress={onLongPress}
                scaleTo={0.94}
                style={{ flex: 1, alignItems: 'center', justifyContent: 'center', minHeight: 48 }}
              >
                <View
                  style={{
                    alignItems: 'center',
                    justifyContent: 'center',
                    paddingVertical: 4,
                    paddingHorizontal: 8,
                    minWidth: 56,
                  }}
                >
                  {icon}
                  <Text
                    style={{
                      ...typography.caption,
                      fontSize: 10,
                      marginTop: Platform.OS === 'ios' ? 4 : 2,
                      color,
                      fontFamily: isFocused ? typography.subtitle.fontFamily : typography.caption.fontFamily,
                      fontWeight: isFocused ? '600' : '400',
                    }}
                    numberOfLines={1}
                  >
                    {typeof label === 'string' ? label : route.name}
                  </Text>
                  {typeof options.tabBarBadge === 'number' && options.tabBarBadge > 0 ? (
                    <View
                      style={{
                        position: 'absolute',
                        top: 0,
                        right: 4,
                        minWidth: 16,
                        height: 16,
                        borderRadius: 8,
                        backgroundColor: colors.danger,
                        alignItems: 'center',
                        justifyContent: 'center',
                        paddingHorizontal: 4,
                      }}
                    >
                      <Text style={{ color: '#fff', fontSize: 10, fontWeight: '700' }}>{options.tabBarBadge}</Text>
                    </View>
                  ) : null}
                </View>
              </PressableScale>
            );
          })}
        </View>
    </View>
  );
}
