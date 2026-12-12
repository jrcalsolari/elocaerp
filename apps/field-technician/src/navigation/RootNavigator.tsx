import { NavigationContainer } from '@react-navigation/native';
import { fieldNavigationTheme } from '../../../field-shared/navigation/fieldNavigationTheme';
import { FieldBootstrapScreen } from '../../../field-shared/components/FieldBootstrapScreen';
import { useFieldSession } from '../context/FieldSessionContext';
import { LoginScreen } from '../screens/LoginScreen';
import { MainTabs } from './MainTabs';

export function RootNavigator() {
  const { bootstrapping, auth, bootstrap } = useFieldSession();

  if (bootstrapping) {
    return (
      <FieldBootstrapScreen message="Restaurando sessão e preferências…" bootstrap={bootstrap} />
    );
  }

  return (
    <NavigationContainer theme={fieldNavigationTheme()}>
      {auth ? <MainTabs /> : <LoginScreen />}
    </NavigationContainer>
  );
}
