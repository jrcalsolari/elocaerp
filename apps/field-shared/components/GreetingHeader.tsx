import type { ReactNode } from 'react';
import { Text, View } from 'react-native';
import { firstNameFromDisplay, greetingForTime } from '../agenda';
import { colors, spacing, typography } from '../theme/tokens';
import { TenantLogo } from './TenantLogo';

type Props = {
  displayName?: string | null;
  trailing?: ReactNode;
  accent?: string;
  companyName?: string | null;
  logoUrl?: string | null;
};

export function GreetingHeader({ displayName, trailing, accent = colors.primary, companyName, logoUrl }: Props) {
  const name = displayName?.trim() ?? '';
  const first = firstNameFromDisplay(name);

  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'space-between',
        marginBottom: spacing.sm,
      }}
    >
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.md, flex: 1, minWidth: 0 }}>
        <TenantLogo companyName={companyName ?? undefined} logoUrl={logoUrl} size={44} />
        <View style={{ flex: 1, minWidth: 0 }}>
          <Text style={{ ...typography.caption, color: colors.textMuted, letterSpacing: 0.3 }}>{greetingForTime()}</Text>
          <Text style={{ ...typography.titleLarge, fontSize: 20, marginTop: 2, letterSpacing: -0.3 }} numberOfLines={1}>
            {first || 'Técnico'}
          </Text>
        </View>
      </View>
      {trailing}
    </View>
  );
}
