import './src/theme/installManagerTheme';
import { FieldAppRoot } from '../field-shared/FieldAppRoot';
import { ManagerSessionProvider } from './src/context/ManagerSessionContext';
import { RootNavigator } from './src/navigation/RootNavigator';

/** Web shell — sessão + navegação (sem módulos nativos exclusivos). */
export default function AppShell() {
  return (
    <FieldAppRoot>
      <ManagerSessionProvider>
        <RootNavigator />
      </ManagerSessionProvider>
    </FieldAppRoot>
  );
}
