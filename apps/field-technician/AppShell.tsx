import './gpsBackground';
import { FieldAppRoot } from '../field-shared/FieldAppRoot';
import { FieldSessionProvider } from './src/context/FieldSessionContext';
import { RootNavigator } from './src/navigation/RootNavigator';

export default function AppShell() {
  return (
    <FieldAppRoot>
      <FieldSessionProvider>
        <RootNavigator />
      </FieldSessionProvider>
    </FieldAppRoot>
  );
}
