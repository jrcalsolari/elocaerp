import { DefaultTheme, type Theme } from '@react-navigation/native';
import { colors } from '../theme/tokens';

/** Fundo e acento lidos na hora, para cada app usar a paleta já aplicada. */
export function fieldNavigationTheme(): Theme {
  return {
    ...DefaultTheme,
    colors: {
      ...DefaultTheme.colors,
      background: colors.canvas,
      card: colors.canvas,
      border: colors.borderSubtle,
      text: colors.text,
      primary: colors.primary,
    },
  };
}
