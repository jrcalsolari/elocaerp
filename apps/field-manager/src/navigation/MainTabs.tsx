import { FontAwesome6 } from '@expo/vector-icons';
import { Platform, View } from 'react-native';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { FieldSessionBootGate } from '../../../field-shared/components/FieldSessionBootGate';
import { OfflineBanner } from '../../../field-shared/components/OfflineBanner';
import { useNetworkStatus } from '../../../field-shared/hooks/useNetworkStatus';
import { tabIcons } from '../../../field-shared/icons';
import { FloatingTabBar } from '../../../field-shared/components/FloatingTabBar';
import { shouldHideFloatingTabBar } from '../../../field-shared/navigation/floatingTabBarStyles';
import { colors } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';
import { AreaDashboardScreen } from '../screens/AreaDashboardScreen';
import { CommercialDocumentDetailScreen } from '../screens/CommercialDocumentDetailScreen';
import { CommercialDocumentsListScreen } from '../screens/CommercialDocumentsListScreen';
import { FinancialTitleDetailScreen } from '../screens/FinancialTitleDetailScreen';
import { FinancialTitlesListScreen } from '../screens/FinancialTitlesListScreen';
import { HomeLauncherScreen } from '../screens/HomeLauncherScreen';
import { ManagerCreateClientScreen } from '../screens/ManagerCreateClientScreen';
import { ManagerCreateQuotationScreen } from '../screens/ManagerCreateQuotationScreen';
import { ManagerCreateSimpleCommercialScreen } from '../screens/ManagerCreateSimpleCommercialScreen';
import { ManagerCreateTicketScreen } from '../screens/ManagerCreateTicketScreen';
import { MapTabScreen } from '../screens/MapTabScreen';
import { MenuScreen } from '../screens/MenuScreen';
import { NotificationsTabScreen } from '../screens/NotificationsTabScreen';
import { PartnerDetailScreen } from '../screens/PartnerDetailScreen';
import { PartnersListScreen } from '../screens/PartnersListScreen';
import { StockBalancesListScreen } from '../screens/StockBalancesListScreen';
import { SummaryTabScreen } from '../screens/SummaryTabScreen';
import { TeamExpensesScreen } from '../screens/TeamExpensesScreen';
import { TeamPendingsScreen } from '../screens/TeamPendingsScreen';
import { TeamTicketsScreen } from '../screens/TeamTicketsScreen';
import { CreateVisitScreen } from '../screens/CreateVisitScreen';
import { VisitDetailScreen } from '../screens/VisitDetailScreen';
import { VisitsListScreen } from '../screens/VisitsListScreen';
import type { FieldStackParamList, HomeStackParamList, MainTabParamList, MenuStackParamList } from './types';

const Tab = createBottomTabNavigator<MainTabParamList>();
const HomeStack = createNativeStackNavigator<HomeStackParamList>();
const FieldStack = createNativeStackNavigator<FieldStackParamList>();
const MenuStack = createNativeStackNavigator<MenuStackParamList>();

function HomeStackScreen() {
  return (
    <HomeStack.Navigator screenOptions={{ headerShown: false }}>
      <HomeStack.Screen name="HomeLauncher" component={HomeLauncherScreen} />
      <HomeStack.Screen name="AreaDashboard" component={AreaDashboardScreen} />
      <HomeStack.Screen name="CommercialDocumentsList" component={CommercialDocumentsListScreen} />
      <HomeStack.Screen name="CommercialDocumentDetail" component={CommercialDocumentDetailScreen} />
      <HomeStack.Screen name="PartnersList" component={PartnersListScreen} />
      <HomeStack.Screen name="PartnerDetail" component={PartnerDetailScreen} />
      <HomeStack.Screen name="FinancialTitlesList" component={FinancialTitlesListScreen} />
      <HomeStack.Screen name="FinancialTitleDetail" component={FinancialTitleDetailScreen} />
      <HomeStack.Screen name="StockBalancesList" component={StockBalancesListScreen} />
      <HomeStack.Screen name="CreateClient" component={ManagerCreateClientScreen} />
      <HomeStack.Screen name="CreateQuotation" component={ManagerCreateQuotationScreen} />
      <HomeStack.Screen name="CreateTicket" component={ManagerCreateTicketScreen} />
      <HomeStack.Screen name="CreateSimpleCommercial" component={ManagerCreateSimpleCommercialScreen} />
    </HomeStack.Navigator>
  );
}

function FieldStackScreen() {
  return (
    <FieldStack.Navigator screenOptions={{ headerShown: false }}>
      <FieldStack.Screen name="FieldDashboard" component={SummaryTabScreen} />
      <FieldStack.Screen name="VisitsList" component={VisitsListScreen} />
      <FieldStack.Screen name="CreateVisit" component={CreateVisitScreen} />
      <FieldStack.Screen name="VisitDetail" component={VisitDetailScreen} />
      <FieldStack.Screen name="MapLive" component={MapTabScreen} />
      <FieldStack.Screen name="TeamPendings" component={TeamPendingsScreen} />
      <FieldStack.Screen name="TeamExpenses" component={TeamExpensesScreen} />
      <FieldStack.Screen name="TeamTickets" component={TeamTicketsScreen} />
    </FieldStack.Navigator>
  );
}

function MenuStackScreen() {
  return (
    <MenuStack.Navigator screenOptions={{ headerShown: false }}>
      <MenuStack.Screen name="MenuHome" component={MenuScreen} />
      <MenuStack.Screen name="TeamPendings" component={TeamPendingsScreen} />
      <MenuStack.Screen name="TeamExpenses" component={TeamExpensesScreen} />
      <MenuStack.Screen name="TeamTickets" component={TeamTicketsScreen} />
    </MenuStack.Navigator>
  );
}

export function MainTabs() {
  const {
    bootstrap,
    notificationUnreadCount,
    sessionHydrating,
    sessionBootError,
    retrySessionBoot,
  } = useManagerSession();
  const isNetworkOnline = useNetworkStatus();
  const primary = colors.primary;

  return (
    <>
      <OfflineBanner visible={isNetworkOnline === false} />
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
                  HomeTab: 'house',
                  FieldTab: 'map-location-dot',
                  NotificationsTab: tabIcons.notifications,
                  MenuTab: tabIcons.menu,
                };
                const iconName = map[route.name] ?? 'circle';
                return <FontAwesome6 name={iconName as 'bell'} size={size - 2} color={color} />;
              },
            })}
          >
            <Tab.Screen name="HomeTab" component={HomeStackScreen} options={{ title: 'Início' }} />
            <Tab.Screen name="FieldTab" component={FieldStackScreen} options={{ title: 'Campo' }} />
            <Tab.Screen
              name="NotificationsTab"
              component={NotificationsTabScreen}
              options={{
                title: 'Alertas',
                tabBarBadge: notificationUnreadCount > 0 ? notificationUnreadCount : undefined,
              }}
            />
            <Tab.Screen
              name="MenuTab"
              component={MenuStackScreen}
              options={{ title: 'Conta', unmountOnBlur: Platform.OS === 'web' }}
            />
          </Tab.Navigator>
        </View>
      </FieldSessionBootGate>
    </>
  );
}
