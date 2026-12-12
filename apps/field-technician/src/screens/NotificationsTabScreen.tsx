import { useNavigation } from '@react-navigation/native';
import type { CompositeNavigationProp } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useState } from 'react';
import { View } from 'react-native';
import { FieldNotificationsList } from '../../../field-shared/components/FieldNotificationsList';
import { type FieldNotificationItem, parseFieldDeepLink } from '../../../field-shared/fieldNotifications';
import { formatHttpError } from '../../../field-shared/httpErrors';
import { colors } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import type { ActivitiesStackParamList, MainTabParamList } from '../navigation/types';

type Nav = CompositeNavigationProp<
  BottomTabNavigationProp<MainTabParamList, 'NotificationsTab'>,
  NativeStackNavigationProp<ActivitiesStackParamList>
>;

export function NotificationsTabScreen() {
  const navigation = useNavigation<Nav>();
  const { client, bootstrap, openVisit, refreshNotificationUnreadCount } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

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
    navigation.navigate('ActivitiesTab', {
      screen: 'VisitDetail',
      params: { initial: detail },
    });
    await load('refresh');
  };

  return (
    <View style={{ flex: 1, backgroundColor: colors.canvas }}>
      <FieldNotificationsList
        items={items}
        loading={loading}
        refreshing={refreshing}
        error={error}
        accentColor={primary}
        emptyMessage="Quando o despacho ou a visita mudar, os avisos aparecem aqui."
        onRefresh={() => load('refresh')}
        onOpen={(item) => void openNotification(item)}
        onMarkAllRead={() => void markAllRead()}
      />
    </View>
  );
}
