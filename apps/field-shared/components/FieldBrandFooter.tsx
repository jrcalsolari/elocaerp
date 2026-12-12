import { Text, View } from 'react-native';
import { colors, spacing, typography } from '../theme/tokens';
import { TenantLogo } from './TenantLogo';

type Props = {
  appTitle: string;
  companyName?: string | null;
  logoUrl?: string | null;
};

/** Rodapé de menu / telas secundárias — marca tenant + produto. */
export function FieldBrandFooter({ appTitle, companyName, logoUrl }: Props) {
  const label = companyName?.trim() || appTitle;

  return (
    <View style={{ alignItems: 'center', paddingVertical: spacing.lg, gap: spacing.sm }}>
      <TenantLogo companyName={companyName ?? undefined} logoUrl={logoUrl} size={56} />
      <Text style={{ ...typography.caption, color: colors.textMuted, textAlign: 'center' }} numberOfLines={2}>
        {label}
      </Text>
      <Text style={{ ...typography.caption, fontSize: 11, color: colors.textMuted, opacity: 0.85 }}>{appTitle}</Text>
    </View>
  );
}
