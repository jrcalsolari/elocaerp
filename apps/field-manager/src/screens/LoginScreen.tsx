import { FieldLoginScreen } from '../../../field-shared/components/FieldLoginScreen';
import { colors } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';

export function LoginScreen() {
  const { login, bootstrap } = useManagerSession();

  return (
    <FieldLoginScreen
      appTitle="Despacho"
      tagline="A equipe de campo, num olhar só"
      deviceName="field-manager-app"
      accentColor={colors.primary}
      login={login}
      bootstrap={bootstrap}
    />
  );
}
