import { highchartsTheme } from '@/config/cockpitTheme';
import { useIsDark } from '@/contexts/ThemeContext';
import { useMemo } from 'react';

/** Recalcula o tema Highcharts quando o usuário alterna claro/escuro. */
export function useHighchartsTheme() {
    const isDark = useIsDark();

    return useMemo(() => highchartsTheme(), [isDark]);
}