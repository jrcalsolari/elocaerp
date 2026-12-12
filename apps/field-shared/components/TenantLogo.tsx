import { Image, Text, View } from 'react-native';
import { fieldProductLogo } from '../brandAssets';
import { colors, radius, typography } from '../theme/tokens';

type Props = {
  companyName?: string;
  logoUrl?: string | null;
  size?: number;
  /** Mostra marca do produto quando não há logo do tenant (padrão: sim). */
  showProductFallback?: boolean;
};

export function TenantLogo({ companyName, logoUrl, size = 72, showProductFallback = true }: Props) {
  if (logoUrl) {
    return (
      <Image
        source={{ uri: logoUrl }}
        accessibilityLabel={companyName ? `Logo ${companyName}` : 'Logo da empresa'}
        style={{ width: size, height: size, borderRadius: radius.sm, resizeMode: 'contain' }}
      />
    );
  }

  if (showProductFallback) {
    return (
      <Image
        source={fieldProductLogo}
        accessibilityLabel="Gestão Hub"
        style={{ width: size, height: size, resizeMode: 'contain' }}
      />
    );
  }

  const initials = (companyName ?? 'Gestão Hub')
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase() ?? '')
    .join('');

  return (
    <View
      style={{
        width: size,
        height: size,
        borderRadius: radius.sm,
        backgroundColor: colors.primary,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Text style={{ ...typography.subtitle, color: '#fff', fontSize: size * 0.35 }}>{initials || 'LF'}</Text>
    </View>
  );
}
