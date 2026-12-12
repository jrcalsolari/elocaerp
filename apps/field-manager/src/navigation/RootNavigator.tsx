import { NavigationContainer } from '@react-navigation/native';
import { fieldNavigationTheme } from '../../../field-shared/navigation/fieldNavigationTheme';
import { FieldBootstrapScreen } from '../../../field-shared/components/FieldBootstrapScreen';
import { useManagerSession } from '../context/ManagerSessionContext';
import { LoginScreen } from '../screens/LoginScreen';
import { MainTabs } from './MainTabs';

export function RootNavigator() {
  const { bootstrapping, auth, bootstrap } = useManagerSession();

  if (bootstrapping) {
    return (
      <FieldBootstrapScreen message="Conectando ao despacho…" bootstrap={bootstrap} />
    );
  }

  return (
    <NavigationContainer theme={fieldNavigationTheme()}>
      {auth ? <MainTabs /> : <LoginScreen />}
    </NavigationContainer>
  );
}
