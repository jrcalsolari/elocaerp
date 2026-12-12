import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { ScrollView, Switch, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { MenuScreenLink } from '../../../field-shared/components/MenuScreenLink';
import { SyncStatusBanner } from '../../../field-shared/components/SyncStatusBanner';
import { useFieldHaptics } from '../../../field-shared/hooks/useFieldHaptics';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import type { MenuStackParamList } from '../navigation/types';

export function MenuScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const {
    bootstrap,
    technician,
    logout,
    pullSync,
    pushSync,
    syncMessage,
    pendingSyncCount,
    syncPushPhase,
    offlineMode,
    setOfflineModeEnabled,
  } = useFieldSession();
  const haptics = useFieldHaptics();
  const insets = useSafeAreaInsets();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const synchronize = () => {
    void pullSync();
    void pushSync();
  };

  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: colors.canvas }}
      contentContainerStyle={{
        padding: spacing.md,
        paddingTop: insets.top + spacing.md,
        paddingBottom: spacing.xxl,
      }}
    >
      <Text style={typography.subtitle}>{technician?.name ?? 'Conta'}</Text>
      {bootstrap?.company_name ? (
        <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: 2, marginBottom: spacing.md }}>
          {bootstrap.company_name}
        </Text>
      ) : (
        <View style={{ height: spacing.md }} />
      )}

      <MenuGlassSection>
        {(bootstrap?.mobile_policy?.show_pending_tasks_menu ?? true) ? (
          <>
            <MenuScreenLink icon="list-check" label="Tarefas pendentes" onPress={() => navigation.navigate('PendingTasks')} />
            <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
          </>
        ) : null}
        <MenuScreenLink icon="clipboard-list" label="Pendências" onPress={() => navigation.navigate('Pendings')} />
        <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
        <MenuScreenLink icon="wallet" label="Despesas" onPress={() => navigation.navigate('Expenses')} />
        <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
        <MenuScreenLink icon="box" label="Mochila" onPress={() => navigation.navigate('Backpack')} />
        <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
        <MenuScreenLink icon="file-invoice" label="Orçamentos" onPress={() => navigation.navigate('Quotations')} />
        <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
        <MenuScreenLink icon="user-plus" label="Novo cliente" onPress={() => navigation.navigate('CustomerCreate')} />
        {(bootstrap?.mobile_policy?.mobile_tickets_enabled ?? true) ? (
          <>
            <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
            <MenuScreenLink icon="ticket" label="Chamados" onPress={() => navigation.navigate('Tickets')} />
          </>
        ) : null}
      </MenuGlassSection>

      <MenuGlassSection>
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 48 }}>
          <Text style={typography.subtitle}>Modo offline</Text>
          <Switch
            value={offlineMode}
            trackColor={{ true: primary, false: colors.borderSubtle }}
            onValueChange={(value) => {
              void haptics.selection();
              void setOfflineModeEnabled(value);
            }}
          />
        </View>
        <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
        <MenuScreenLink
          icon="arrows-rotate"
          label={pendingSyncCount > 0 ? `Sincronizar (${pendingSyncCount})` : 'Sincronizar'}
          onPress={synchronize}
        />
        <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
        <MenuScreenLink icon="layer-group" label="Fila de envio" onPress={() => navigation.navigate('SyncQueue')} />
        <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
        <MenuScreenLink icon="right-from-bracket" label="Sair" tone="danger" onPress={() => logout()} />
      </MenuGlassSection>

      <SyncStatusBanner
        pendingCount={pendingSyncCount}
        syncPhase={syncPushPhase}
        message={syncMessage || undefined}
        onPressSync={synchronize}
      />
    </ScrollView>
  );
}
