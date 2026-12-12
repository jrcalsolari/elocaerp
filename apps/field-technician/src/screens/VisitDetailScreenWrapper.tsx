import { useFocusEffect, useNavigation, useRoute } from '@react-navigation/native';
import type { CompositeNavigationProp } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RouteProp } from '@react-navigation/native';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { OfflineBanner } from '../../../field-shared/components/OfflineBanner';
import { todayIsoDate } from '../../../field-shared/agenda';
import { colors } from '../../../field-shared/theme/tokens';
import { useNetworkStatus } from '../../../field-shared/hooks/useNetworkStatus';
import { VisitDetailScreen } from './VisitDetailScreen';
import type { VisitDetailPayload } from '../types/visitDetailPayload';
import { useFieldSession } from '../context/FieldSessionContext';
import type { ActivitiesStackParamList, MainTabParamList } from '../navigation/types';

type Nav = CompositeNavigationProp<
  NativeStackNavigationProp<ActivitiesStackParamList, 'VisitDetail'>,
  BottomTabNavigationProp<MainTabParamList>
>;

export function VisitDetailScreenWrapper() {
  const route = useRoute<RouteProp<ActivitiesStackParamList, 'VisitDetail'>>();
  const navigation = useNavigation<Nav>();
  const {
    client,
    bootstrap,
    refreshVisitDetail,
    queueTransition,
    createVisitAttachment,
    offlineMode,
    isNetworkOnline,
  } = useFieldSession();
  const networkFromHook = useNetworkStatus();
  const online = isNetworkOnline ?? networkFromHook;
  const queueWrites = offlineMode || online === false;
  const checkInRadiusM = bootstrap?.mobile_settings?.check_in_radius_meters ?? 300;
  const allowOutOfOrderStart = bootstrap?.mobile_settings?.allow_out_of_order_start ?? true;
  const allowPhotoGallery = bootstrap?.mobile_settings?.allow_photo_gallery !== false;
  const [detail, setDetail] = useState<VisitDetailPayload>(route.params.initial);
  const [focusRefreshKey, setFocusRefreshKey] = useState(0);

  useFocusEffect(
    useCallback(() => {
      setFocusRefreshKey((key) => key + 1);
    }, []),
  );

  return (
    <View style={{ flex: 1 }}>
      <OfflineBanner visible={offlineMode || online === false} manualOffline={offlineMode} />
      <VisitDetailScreen
        detail={detail}
        client={client}
        onBack={() => navigation.goBack()}
        onUpdated={async () => {
          const next = await refreshVisitDetail(detail.data.id);
          if (next) {
            setDetail(next);
          }
        }}
        onQueueTransition={queueTransition}
        queueWrites={queueWrites}
        onUploadAttachment={createVisitAttachment}
        checkInRadiusM={checkInRadiusM}
        allowOutOfOrderStart={allowOutOfOrderStart}
        allowPhotoGallery={allowPhotoGallery}
        onOpenPendings={() =>
          navigation.navigate('MenuTab', {
            screen: 'Pendings',
            params: { visitId: detail.data.id },
          })
        }
        onOpenExpenses={() =>
          navigation.navigate('MenuTab', {
            screen: 'Expenses',
            params: { visitId: detail.data.id },
          })
        }
        focusRefreshKey={focusRefreshKey}
        accentColor={bootstrap?.theme?.primary ?? colors.primary}
        onNavigateToVisit={() => {
          const scheduled = detail.data.scheduled_at;
          const date = scheduled ? scheduled.slice(0, 10) : todayIsoDate();
          navigation.navigate('DayNavigation', { date, focusVisitId: detail.data.id });
        }}
        onOpenServiceOrder={() => navigation.navigate('ServiceOrder', { initial: detail })}
      />
    </View>
  );
}
