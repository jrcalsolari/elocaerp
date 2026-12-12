import { FieldLoginScreen } from '../../../field-shared/components/FieldLoginScreen';
import { colors } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';

export function LoginScreen() {
  const { login, bootstrap } = useFieldSession();
  return (
    <FieldLoginScreen
      appTitle="Gestão Hub Campo"
      tagline="Trabalhe com agilidade"
      deviceName="field-technician-app"
      accentColor={bootstrap?.theme?.primary ?? colors.primary}
      login={login}
      bootstrap={bootstrap}
    />
  );
}
