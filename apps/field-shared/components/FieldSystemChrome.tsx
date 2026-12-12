import { useEffect } from 'react';
import { Platform, StatusBar } from 'react-native';
import { colors } from '../theme/tokens';

type Props = {
  /** Fundo da faixa do sistema (status bar). Padrão: canvas do app. */
  backgroundColor?: string;
  /** Ícones escuros em fundo claro. */
  barStyle?: 'dark-content' | 'light-content';
};

/**
 * Alinha status bar nativa ao fundo do app (evita tarja branca acima do conteúdo).
 * Web: no-op.
 */
export function FieldSystemChrome({
  backgroundColor = colors.canvas,
  barStyle = 'dark-content',
}: Props) {
  useEffect(() => {
    if (Platform.OS === 'android') {
      StatusBar.setBackgroundColor(backgroundColor, true);
      StatusBar.setTranslucent(false);
    }
  }, [backgroundColor]);

  if (Platform.OS === 'web') {
    return null;
  }

  return <StatusBar barStyle={barStyle} backgroundColor={backgroundColor} translucent={false} />;
}
