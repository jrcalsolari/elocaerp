import { BlurView } from 'expo-blur';
import type { ReactNode } from 'react';
import { Platform, StyleSheet, View, type ViewStyle } from 'react-native';
import { colors } from '../theme/tokens';

type Props = {
  children: ReactNode;
  style?: ViewStyle | ViewStyle[];
  /** iOS blur strength; Android/web usam superfície sólida. */
  intensity?: number;
  tint?: 'light' | 'dark' | 'default';
  borderRadius?: number;
};

const SHADOW_KEYS = ['shadowColor', 'shadowOffset', 'shadowOpacity', 'shadowRadius', 'elevation'] as const;

const LAYOUT_SHELL_KEYS = [
  'flex',
  'flexGrow',
  'flexShrink',
  'flexBasis',
  'alignSelf',
  'width',
  'height',
  'minWidth',
  'minHeight',
  'maxWidth',
  'maxHeight',
  'margin',
  'marginTop',
  'marginBottom',
  'marginLeft',
  'marginRight',
  'marginHorizontal',
  'marginVertical',
] as const;

function splitShadowAndLayout(flat: ViewStyle): {
  inner: ViewStyle;
  shadow: ViewStyle;
  shell: ViewStyle;
} {
  const inner: ViewStyle = { ...flat };
  const shadow: ViewStyle = {};
  const shell: ViewStyle = {};

  for (const key of SHADOW_KEYS) {
    const value = flat[key];
    if (value != null) {
      shadow[key] = value;
      delete inner[key];
    }
  }

  for (const key of LAYOUT_SHELL_KEYS) {
    const value = flat[key];
    if (value != null) {
      shell[key] = value;
      delete inner[key];
    }
  }

  return { inner, shadow, shell };
}

function solidSurfaceStyle(flatStyle: ViewStyle): ViewStyle[] {
  return [
    flatStyle,
    {
      backgroundColor: colors.surface,
      borderWidth: flatStyle.borderWidth ?? 1,
      borderColor: (flatStyle.borderColor as string | undefined) ?? colors.borderSubtle,
      overflow: flatStyle.overflow ?? 'visible',
    },
  ];
}

export function GlassSurface({ children, style, intensity = 80, tint = 'light', borderRadius = 0 }: Props) {
  const flatStyle = StyleSheet.flatten(style) ?? {};
  const radius = borderRadius || (typeof flatStyle.borderRadius === 'number' ? flatStyle.borderRadius : 0);

  if (Platform.OS !== 'ios') {
    return <View style={solidSurfaceStyle({ ...flatStyle, borderRadius: radius })}>{children}</View>;
  }

  return (
    <View style={[flatStyle, { overflow: 'hidden', borderRadius: radius }]}>
      <BlurView intensity={intensity} tint={tint} style={StyleSheet.absoluteFillObject} />
      <View
        pointerEvents="none"
        style={[StyleSheet.absoluteFillObject, { backgroundColor: 'rgba(255, 255, 255, 0.35)' }]}
      />
      {children}
    </View>
  );
}

/**
 * Cards, linhas de lista, campos — superfície sólida (sem blur).
 * Sombra/elevation ficam em wrapper externo para evitar clipping no Android.
 */
export function GlassChrome({ children, style }: { children: ReactNode; style?: ViewStyle | ViewStyle[] }) {
  const flat = StyleSheet.flatten(style) ?? {};
  const { inner, shadow, shell } = splitShadowAndLayout(flat);
  const borderRadius = typeof inner.borderRadius === 'number' ? inner.borderRadius : 0;
  const overflow = inner.overflow ?? 'visible';

  const surfaceStyle: ViewStyle = {
    ...inner,
    backgroundColor: colors.surface,
    borderWidth: inner.borderWidth ?? 1,
    borderColor: (inner.borderColor as string | undefined) ?? colors.borderSubtle,
    borderRadius,
    overflow,
    alignSelf: 'stretch',
  };

  const hasShadow = Object.keys(shadow).length > 0;

  if (!hasShadow) {
    return <View style={[surfaceStyle, shell]}>{children}</View>;
  }

  /** Android: elevation em wrapper transparente gera retângulo cinza e clipping. */
  if (Platform.OS === 'android') {
    return <View style={[shell, surfaceStyle]}>{children}</View>;
  }

  return (
    <View
      style={[
        shell,
        shadow,
        {
          borderRadius,
          overflow: 'visible',
          backgroundColor: 'transparent',
        },
      ]}
    >
      <View style={surfaceStyle}>{children}</View>
    </View>
  );
}
