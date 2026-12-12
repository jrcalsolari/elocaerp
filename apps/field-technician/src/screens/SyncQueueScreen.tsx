import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useState } from 'react';
import { FlatList, Text } from 'react-native';
import { Button } from '../../../field-shared/components/Button';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { SyncQueueRow } from '../../../field-shared/components/SyncQueueRow';
import { type SyncOperation } from '../../../field-shared/storage';
import { syncPushPhaseLabel } from '../../../field-shared/syncQueueUi';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import type { MenuStackParamList } from '../navigation/types';

export function SyncQueueScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const { refreshSyncQueue, pushSync, pendingSyncCount, syncPushPhase, bootstrap } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const [items, setItems] = useState<SyncOperation[]>([]);

  const reload = useCallback(async () => {
    setItems(await refreshSyncQueue());
  }, [refreshSyncQueue]);

  useEffect(() => {
    void reload();
  }, [reload, pendingSyncCount, syncPushPhase]);

  const syncing = syncPushPhase === 'syncing';
  const phaseHint = syncPushPhaseLabel(syncPushPhase);
  const rowPhase = syncPushPhase === 'idle' ? 'idle' : syncPushPhase;

  return (
    <FieldStackScaffold
      title="Fila offline"
      subtitle={syncing ? 'Enviando operações…' : 'Operações aguardando rede'}
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={primary}
      metrics={[
        { icon: 'layer-group', label: 'Pendentes', value: pendingSyncCount },
        { icon: 'list', label: 'Na fila', value: items.length },
      ]}
      toolbar={
        <MenuGlassSection title="Sincronizar">
          {phaseHint ? (
            <Text
              style={{
                ...typography.caption,
                marginBottom: spacing.sm,
                color: syncPushPhase === 'failed' ? colors.danger : colors.textSecondary,
              }}
            >
              {phaseHint}
            </Text>
          ) : null}
          <Button
            label={syncing ? 'Enviando…' : 'Enviar agora'}
            onPress={() => pushSync().then(() => reload())}
            disabled={pendingSyncCount === 0 || syncing}
            loading={syncing}
            fullWidth
          />
          <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.textMuted, textAlign: 'center' }}>
            Transições, fotos, pendências e despesas offline.
          </Text>
        </MenuGlassSection>
      }
    >
      <FlatList
        data={items}
        keyExtractor={(_, index) => String(index)}
        contentContainerStyle={{ paddingHorizontal: spacing.md, paddingBottom: spacing.xxl, flexGrow: 1 }}
        renderItem={({ item, index }) => (
          <FadeInUp delay={index * 24}>
            <SyncQueueRow index={index} operation={item} queuePhase={rowPhase} />
          </FadeInUp>
        )}
        ListEmptyComponent={<EmptyState title="Fila vazia" message="Tudo sincronizado com o servidor." icon="cloud-arrow-up" />}
      />
    </FieldStackScaffold>
  );
}
