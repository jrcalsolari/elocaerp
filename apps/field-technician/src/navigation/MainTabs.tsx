import { FontAwesome6 } from '@expo/vector-icons';
import { View } from 'react-native';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { useNavigation, useRoute, type RouteProp } from '@react-navigation/native';
import { createNativeStackNavigator, type NativeStackNavigationProp } from '@react-navigation/native-stack';
import { FieldSessionBootGate } from '../../../field-shared/components/FieldSessionBootGate';
import { OfflineBanner } from '../../../field-shared/components/OfflineBanner';
import { useNetworkStatus } from '../../../field-shared/hooks/useNetworkStatus';
import { tabIcons } from '../../../field-shared/icons';
import { FloatingTabBar } from '../../../field-shared/components/FloatingTabBar';
import { shouldHideFloatingTabBar } from '../../../field-shared/navigation/floatingTabBarStyles';
import { colors } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import { ActivitiesListScreen } from '../screens/ActivitiesListScreen';
import { BackpackScreen } from '../screens/BackpackScreen';
import { ExpensesScreen } from '../screens/ExpensesScreen';
import { MenuScreen } from '../screens/MenuScreen';
import { PendingsScreen } from '../screens/PendingsScreen';
import { ProductivityScreen } from '../screens/ProductivityScreen';
import { SyncQueueScreen } from '../screens/SyncQueueScreen';
import { ReimbursementsScreen } from '../screens/ReimbursementsScreen';
import { ServiceOrderScreen } from '../screens/ServiceOrderScreen';
import { StorageHubScreen } from '../screens/StorageHubScreen';
import { QuotationsScreen } from '../screens/QuotationsScreen';
import { VehiclesScreen } from '../screens/VehiclesScreen';
import { TicketsScreen } from '../screens/TicketsScreen';
import { CustomerCreateScreen } from '../screens/CustomerCreateScreen';
import { PendingTasksScreen } from '../screens/PendingTasksScreen';
import { StorageRequestsScreen } from '../screens/StorageRequestsScreen';
import { MapTabScreen } from '../screens/MapTabScreen';
import { NotificationsTabScreen } from '../screens/NotificationsTabScreen';
import { DayNavigationScreen } from '../screens/DayNavigationScreen';
import { VisitDetailScreenWrapper } from '../screens/VisitDetailScreenWrapper';
import type { ActivitiesStackParamList, MainTabParamList, MenuStackParamList } from './types';

const Tab = createBottomTabNavigator<MainTabParamList>();
const ActivitiesStack = createNativeStackNavigator<ActivitiesStackParamList>();
const MenuStack = createNativeStackNavigator<MenuStackParamList>();

function MenuStackScreen() {
  return (
    <MenuStack.Navigator screenOptions={{ headerShown: false }}>
      <MenuStack.Screen name="MenuHome" component={MenuScreen} />
      <MenuStack.Screen name="Pendings" component={PendingsScreen} />
      <MenuStack.Screen name="Expenses" component={ExpensesScreen} />
      <MenuStack.Screen name="Productivity" component={ProductivityScreen} />
      <MenuStack.Screen name="Backpack" component={BackpackScreen} />
      <MenuStack.Screen name="SyncQueue" component={SyncQueueScreen} />
      <MenuStack.Screen name="Reimbursements" component={ReimbursementsMenuScreen} />
      <MenuStack.Screen name="StorageHub" component={StorageHubMenuScreen} />
      <MenuStack.Screen name="Quotations" component={QuotationsMenuScreen} />
      <MenuStack.Screen name="Vehicles" component={VehiclesMenuScreen} />
      <MenuStack.Screen name="Tickets" component={TicketsMenuScreen} />
      <MenuStack.Screen name="CustomerCreate" component={CustomerCreateMenuScreen} />
      <MenuStack.Screen name="PendingTasks" component={PendingTasksMenuScreen} />
      <MenuStack.Screen name="StorageRequests" component={StorageRequestsMenuScreen} />
    </MenuStack.Navigator>
  );
}

function StorageHubMenuScreen() {
  const { client } = useFieldSession();
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const route = useRoute<RouteProp<MenuStackParamList, 'StorageHub'>>();
  return (
    <StorageHubScreen
      client={client}
      onBack={() => navigation.goBack()}
      visitId={route.params?.visitId}
    />
  );
}

function QuotationsMenuScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  return <QuotationsScreen onBack={() => navigation.goBack()} />;
}

function VehiclesMenuScreen() {
  const { client } = useFieldSession();
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  return <VehiclesScreen client={client} onBack={() => navigation.goBack()} />;
}

function TicketsMenuScreen() {
  const { client } = useFieldSession();
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  return <TicketsScreen client={client} onBack={() => navigation.goBack()} />;
}

function CustomerCreateMenuScreen() {
  const { client } = useFieldSession();
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  return <CustomerCreateScreen client={client} onBack={() => navigation.goBack()} />;
}

function PendingTasksMenuScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  return <PendingTasksScreen onBack={() => navigation.goBack()} />;
}

function StorageRequestsMenuScreen() {
  const { client } = useFieldSession();
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const route = useRoute<RouteProp<MenuStackParamList, 'StorageRequests'>>();
  return (
    <StorageRequestsScreen
      client={client}
      onBack={() => navigation.goBack()}
      visitId={route.params?.visitId}
    />
  );
}

function ReimbursementsMenuScreen() {
  const { client } = useFieldSession();
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  return <ReimbursementsScreen client={client} onBack={() => navigation.goBack()} />;
}

function ServiceOrderStackScreen() {
  const route = useRoute<RouteProp<ActivitiesStackParamList, 'ServiceOrder'>>();
  const navigation = useNavigation<NativeStackNavigationProp<ActivitiesStackParamList>>();
  const { client, offlineMode, isNetworkOnline, enqueueOperation } = useFieldSession();
  const online = useNetworkStatus();
  const queueWrites = offlineMode || (isNetworkOnline ?? online) === false;
  return (
    <ServiceOrderScreen
      detail={route.params.initial}
      client={client}
      onBack={() => navigation.goBack()}
      queueWrites={queueWrites}
      onQueueOrderLine={async (payload) => {
        await enqueueOperation({ kind: 'order_line', payload });
      }}
    />
  );
}

function ActivitiesStackScreen() {
  return (
    <ActivitiesStack.Navigator screenOptions={{ headerShown: false }}>
      <ActivitiesStack.Screen name="ActivitiesList" component={ActivitiesListScreen} />
      <ActivitiesStack.Screen name="VisitDetail" component={VisitDetailScreenWrapper} />
      <ActivitiesStack.Screen name="ServiceOrder" component={ServiceOrderStackScreen} />
      <ActivitiesStack.Screen name="DayNavigation" component={DayNavigationScreen} />
    </ActivitiesStack.Navigator>
  );
}

export function MainTabs() {
  const {
    bootstrap,
    notificationUnreadCount,
    offlineMode,
    sessionHydrating,
    sessionBootError,
    retrySessionBoot,
  } = useFieldSession();
  const isNetworkOnline = useNetworkStatus();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const showOfflineBanner = offlineMode || isNetworkOnline === false;

  return (
    <>
      <OfflineBanner visible={showOfflineBanner} manualOffline={offlineMode} />
      <FieldSessionBootGate
        hydrating={sessionHydrating}
        error={sessionBootError}
        bootstrap={bootstrap}
        onRetry={retrySessionBoot}
      >
      <View style={{ flex: 1, backgroundColor: colors.canvas }}>
      <Tab.Navigator
        tabBar={(props) =>
          shouldHideFloatingTabBar(props.state) ? null : <FloatingTabBar {...props} accent={primary} />
        }
        screenOptions={({ route }) => ({
          headerShown: false,
          tabBarStyle: { display: 'none' },
          tabBarIcon: ({ color, size }) => {
            const map: Record<string, string> = {
              ActivitiesTab: tabIcons.activities,
              MapTab: tabIcons.map,
              NotificationsTab: tabIcons.notifications,
              MenuTab: tabIcons.menu,
            };
            const iconName = map[route.name] ?? 'circle';
            return <FontAwesome6 name={iconName as 'bell'} size={size - 2} color={color} />;
          },
        })}
      >
        <Tab.Screen name="ActivitiesTab" component={ActivitiesStackScreen} options={{ title: 'Atividades' }} />
        <Tab.Screen name="MapTab" component={MapTabScreen} options={{ title: 'Mapa' }} />
        <Tab.Screen
          name="NotificationsTab"
          component={NotificationsTabScreen}
          options={{
            title: 'Alertas',
            tabBarBadge: notificationUnreadCount > 0 ? notificationUnreadCount : undefined,
          }}
        />
        <Tab.Screen name="MenuTab" component={MenuStackScreen} options={{ title: 'Menu' }} />
      </Tab.Navigator>
      </View>
      </FieldSessionBootGate>
    </>
  );
}
