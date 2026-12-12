import type { TextStyle, ViewStyle } from 'react-native';

/** Gestão Hub Field v3 — Dayflow (premium mobile). */
export const colors = {
  /** CTA principal e texto de máximo contraste */
  ink: '#0B1220',
  primary: '#0850F2',
  managerHeader: '#0A1A44',
  /** Fundo da aplicação */
  canvas: '#F5F6F8',
  /** @deprecated alias — use canvas */
  background: '#F5F6F8',
  surface: '#FFFFFF',
  surfaceElevated: '#FFFFFF',
  surfaceMuted: '#EEF1F5',
  accentSoft: '#E8EEFC',
  text: '#0F172A',
  textSecondary: '#64748B',
  textMuted: '#94A3B8',
  border: '#E2E8F0',
  borderSubtle: '#F1F5F9',
  danger: '#DC2626',
  success: '#16A34A',
  warning: '#D97706',
  overlay: 'rgba(15, 23, 42, 0.45)',
};

export const spacing = {
  xs: 4,
  sm: 8,
  md: 16,
  lg: 24,
  xl: 32,
  xxl: 40,
};

export const radius = {
  sm: 10,
  md: 16,
  lg: 20,
  xl: 24,
  pill: 999,
};

export const fontFamily = {
  regular: 'Inter_400Regular',
  medium: 'Inter_500Medium',
  semibold: 'Inter_600SemiBold',
  bold: 'Inter_700Bold',
};

const baseText = (color: string): Pick<TextStyle, 'color' | 'fontFamily'> => ({
  color,
  fontFamily: fontFamily.regular,
});

export const typography = {
  displayHero: {
    ...baseText(colors.text),
    fontSize: 32,
    fontWeight: '700' as const,
    fontFamily: fontFamily.bold,
    letterSpacing: -0.8,
    lineHeight: 38,
  },
  display: {
    ...baseText(colors.text),
    fontSize: 28,
    fontWeight: '700' as const,
    fontFamily: fontFamily.bold,
    letterSpacing: -0.5,
  },
  titleLarge: {
    ...baseText(colors.text),
    fontSize: 22,
    fontWeight: '700' as const,
    fontFamily: fontFamily.bold,
    letterSpacing: -0.3,
  },
  title: {
    ...baseText(colors.text),
    fontSize: 18,
    fontWeight: '600' as const,
    fontFamily: fontFamily.semibold,
  },
  subtitle: {
    ...baseText(colors.text),
    fontSize: 17,
    fontWeight: '600' as const,
    fontFamily: fontFamily.semibold,
  },
  body: {
    ...baseText(colors.text),
    fontSize: 16,
    fontWeight: '400' as const,
    lineHeight: 22,
  },
  label: {
    ...baseText(colors.textSecondary),
    fontSize: 14,
    fontWeight: '500' as const,
    fontFamily: fontFamily.medium,
  },
  caption: {
    ...baseText(colors.textSecondary),
    fontSize: 13,
    fontWeight: '400' as const,
    lineHeight: 18,
  },
  /** Hora em destaque (agenda / hero). */
  timeHero: {
    ...baseText(colors.text),
    fontSize: 20,
    fontWeight: '700' as const,
    fontFamily: fontFamily.bold,
    fontVariant: ['tabular-nums'] as TextStyle['fontVariant'],
    letterSpacing: -0.2,
  },
  timeColumn: {
    ...baseText(colors.text),
    fontSize: 15,
    fontWeight: '700' as const,
    fontFamily: fontFamily.bold,
    fontVariant: ['tabular-nums'] as TextStyle['fontVariant'],
  },
};

export const touchMinHeight = 48;

export const shadow = {
  card: {
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.06,
    shadowRadius: 16,
    elevation: 3,
  } satisfies ViewStyle,
  elevated: {
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 8 },
    shadowOpacity: 0.08,
    shadowRadius: 24,
    elevation: 6,
  } satisfies ViewStyle,
  footer: {
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: -4 },
    shadowOpacity: 0.06,
    shadowRadius: 16,
    elevation: 8,
  } satisfies ViewStyle,
  tabBar: {
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.08,
    shadowRadius: 12,
    elevation: 6,
  } satisfies ViewStyle,
  toast: {
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.12,
    shadowRadius: 16,
    elevation: 6,
  } satisfies ViewStyle,
};

/** @deprecated use typography.titleLarge — compat legado */
export const legacyTypography = {
  title: typography.titleLarge,
};
