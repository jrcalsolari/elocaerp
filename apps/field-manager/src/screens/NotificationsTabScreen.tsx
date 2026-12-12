import { useNavigation } from '@react-navigation/native';
import type { CompositeNavigationProp } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useState } from 'react';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors, formatHttpError, parseFieldDeepLink, type FieldNotificationItem } from '../../../field-shared';
import { FieldNotificationsList } from '../../../field-shared/components/FieldNotificationsList';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { MainTabParamList } from '../navigation/types';

type Nav = BottomTabNavigationProp<MainTabParamList, 'NotificationsTab'>;

export function NotificationsTabScreen() {
  const navigation = useNavigation<Nav>();
  const { client, openVisit, refreshNotificationUnreadCount } = useManagerSession();
  const accent = colors.primary;

  const [items, setItems] = useState<FieldNotificationItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');

  const load = useCallback(async (mode: 'initial' | 'refresh' = 'initial') => {
    if (mode === 'refresh') {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    setError('');
    try {
      const { data } = await client.get<{ data: FieldNotificationItem[] }>('/field/mobile/notifications');
      setItems(data.data ?? []);
      await refreshNotificationUnreadCount();
    } catch (err) {
      setItems([]);
      setError(formatHttpError(err, 'Não foi possível carregar alertas.'));
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [client, refreshNotificationUnreadCount]);

  useEffect(() => {
    load('initial');
  }, [load]);

  const markAllRead = async () => {
    try {
      await client.post('/field/mobile/notifications/mark-read');
      await load('refresh');
    } catch (err) {
      setError(formatHttpError(err, 'Falha ao marcar como lidas.'));
    }
  };

  const openNotification = async (item: FieldNotificationItem) => {
    try {
      await client.post(`/field/mobile/notifications/${item.id}/read`);
    } catch {
      // still open target
    }
    const link = parseFieldDeepLink(item.url);
    if (!link?.visitId) {
      setError('Este alerta não abre uma visita.');
      await load('refresh');
      return;
    }
    const detail = await openVisit(link.visitId);
    if (!detail?.data?.id) {
      setError('Não foi possível abrir a visita deste alerta.');
      return;
    }
    navigation.navigate('FieldTab', {
      screen: 'VisitDetail',
      params: { initial: detail },
    });
    await load('refresh');
  };

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.canvas }} edges={['top']}>
      <FieldNotificationsList
        items={items}
        loading={loading}
        refreshing={refreshing}
        error={error}
        accentColor={accent}
        emptyMessage="Avisos operacionais e de despacho aparecem aqui."
        onRefresh={() => load('refresh')}
        onOpen={(item) => void openNotification(item)}
        onMarkAllRead={() => void markAllRead()}
      />
    </SafeAreaView>
  );
}
