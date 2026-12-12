import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Text, View, useWindowDimensions } from 'react-native';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, spacing, typography } from '../theme/tokens';
import { Button } from './Button';
import { ScreenScaffold } from './ScreenScaffold';
import { TenantLogo } from './TenantLogo';
import { TextField } from './TextField';
import { useToast } from './Toast';

type Props = {
  appTitle: string;
  tagline: string;
  deviceName: string;
  accentColor?: string;
  login: (email: string, password: string, deviceName: string) => Promise<string | null>;
  bootstrap?: { company_name?: string; logo_url?: string | null; theme?: { primary?: string } } | null;
};

export function FieldLoginScreen({ appTitle, tagline, deviceName, login, bootstrap }: Props) {
  const toast = useToast();
  const haptics = useFieldHaptics();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [emailError, setEmailError] = useState('');
  const [passwordError, setPasswordError] = useState('');
  const [loading, setLoading] = useState(false);
  const { width } = useWindowDimensions();
  const formWidth = Platform.OS === 'web' ? Math.min(420, width - spacing.lg * 2) : '100%';

  const onSubmit = async () => {
    setEmailError('');
    setPasswordError('');
    if (!email.trim()) {
      setEmailError('Informe o e-mail.');
      return;
    }
    if (!password) {
      setPasswordError('Informe a senha.');
      return;
    }
    setLoading(true);
    const message = await login(email.trim(), password, deviceName);
    setLoading(false);
    if (message) {
      setPasswordError(message);
      toast.show(message, 'error');
    } else {
      void haptics.success();
    }
  };

  return (
    <ScreenScaffold scroll={false} centerContent contentStyle={{ paddingBottom: spacing.xl }}>
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        style={{ width: formWidth, alignSelf: 'center' }}
      >
        <View style={{ alignItems: 'center', marginBottom: spacing.xl }}>
          <TenantLogo companyName={bootstrap?.company_name} logoUrl={bootstrap?.logo_url} size={88} />
          <Text style={{ ...typography.titleLarge, textAlign: 'center', marginTop: spacing.md }}>{appTitle}</Text>
          <Text
            style={{
              ...typography.body,
              color: colors.textSecondary,
              textAlign: 'center',
              marginTop: spacing.xs,
            }}
          >
            {tagline}
          </Text>
        </View>
        <TextField
          label="E-mail"
          autoCapitalize="none"
          keyboardType="email-address"
          autoComplete="email"
          value={email}
          onChangeText={setEmail}
          placeholder="seu@email.com"
          error={emailError || undefined}
        />
        <TextField
          label="Senha"
          secureTextEntry
          value={password}
          onChangeText={setPassword}
          placeholder="••••••••"
          error={passwordError || undefined}
          onSubmitEditing={() => void onSubmit()}
        />
        <Button label="Entrar" onPress={() => void onSubmit()} loading={loading} fullWidth />
      </KeyboardAvoidingView>
    </ScreenScaffold>
  );
}
