import { FontAwesome6 } from '@expo/vector-icons';
import { ActivityIndicator, Image, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { fieldProductLogo } from '../brandAssets';
import { colors, spacing, typography } from '../theme/tokens';
import { Button } from './Button';
import { TenantLogo } from './TenantLogo';

type Props = {
  message?: string;
  bootstrap?: { company_name?: string; logo_url?: string | null; theme?: { primary?: string } } | null;
  variant?: 'loading' | 'error';
  errorMessage?: string;
  onRetry?: () => void;
};

/** Tela de carga pós-splash — ícone centralizado + texto do que está acontecendo. */
export function FieldBootstrapScreen({
  message = 'Carregando…',
  bootstrap,
  variant = 'loading',
  errorMessage,
  onRetry,
}: Props) {
  const insets = useSafeAreaInsets();
  const accent = bootstrap?.theme?.primary ?? colors.primary;
  const isError = variant === 'error';
  const logoSize = 120;

  return (
    <View
      style={{
        flex: 1,
        backgroundColor: colors.canvas,
        paddingTop: insets.top,
        paddingBottom: insets.bottom,
        paddingHorizontal: spacing.lg,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      {isError ? (
        <>
          <View
            style={{
              width: logoSize,
              height: logoSize,
              borderRadius: logoSize / 2,
              backgroundColor: '#FEE2E2',
              alignItems: 'center',
              justifyContent: 'center',
              marginBottom: spacing.lg,
            }}
          >
            <FontAwesome6 name="wifi" size={40} color={colors.danger} />
          </View>
          <Text style={{ ...typography.subtitle, textAlign: 'center' }}>Sem conexão</Text>
          <Text
            style={{
              ...typography.body,
              color: colors.textSecondary,
              textAlign: 'center',
              marginTop: spacing.sm,
              maxWidth: 320,
            }}
          >
            {errorMessage ?? 'Não foi possível carregar os dados iniciais. Verifique a internet e tente novamente.'}
          </Text>
          {onRetry ? (
            <View style={{ marginTop: spacing.lg, width: '100%', maxWidth: 320 }}>
              <Button label="Tentar novamente" onPress={onRetry} fullWidth />
            </View>
          ) : null}
        </>
      ) : (
        <>
          {bootstrap?.logo_url ? (
            <TenantLogo companyName={bootstrap.company_name} logoUrl={bootstrap.logo_url} size={logoSize} />
          ) : (
            <Image
              source={fieldProductLogo}
              accessibilityLabel="Gestão Hub"
              style={{ width: logoSize, height: logoSize, resizeMode: 'contain' }}
            />
          )}

          <Text
            style={{
              ...typography.body,
              color: colors.textSecondary,
              textAlign: 'center',
              marginTop: spacing.lg,
              maxWidth: 320,
              lineHeight: 22,
            }}
          >
            {message}
          </Text>

          <ActivityIndicator style={{ marginTop: spacing.lg }} size="small" color={accent} />
        </>
      )}
    </View>
  );
}
