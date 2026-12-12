import { useNavigation } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { ScrollView, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldBrandFooter } from '../../../field-shared/components/FieldBrandFooter';
import { GreetingHeader } from '../../../field-shared/components/GreetingHeader';
import { MenuCockpitPanel } from '../../../field-shared/components/MenuCockpitPanel';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { MenuScreenLink } from '../../../field-shared/components/MenuScreenLink';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { buildManagerMenuSections } from '../config/managerMenu';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { MainTabParamList, MenuStackParamList } from '../navigation/types';

export function MenuScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const tabs = navigation.getParent<BottomTabNavigationProp<MainTabParamList>>();
  const { bootstrap, logout, technicians, notificationUnreadCount } = useManagerSession();
  const accent = colors.primary;
  const modules = bootstrap?.modules ?? {};

  const ctx = { tabs, menu: navigation };
  const sections = buildManagerMenuSections(ctx, modules);

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.canvas }} edges={['top']}>
      <ScrollView contentContainerStyle={{ padding: spacing.md, paddingBottom: tabBarContentPaddingBottom }}>
        <FadeInUp delay={0}>
          <GreetingHeader
            displayName={bootstrap?.company_name ?? 'Gestor'}
            accent={accent}
            companyName={bootstrap?.company_name}
            logoUrl={bootstrap?.logo_url}
          />
        </FadeInUp>

        <FadeInUp delay={40}>
          <MenuCockpitPanel
            accentColor={accent}
            eyebrow="Despacho"
            title={bootstrap?.company_name ?? 'Gestão Hub'}
            metrics={[
              { icon: 'users', label: 'Colaboradores', value: technicians.length },
              { icon: 'bell', label: 'Alertas', value: notificationUnreadCount, hint: 'Não lidos' },
            ]}
          />
        </FadeInUp>

        {sections.map((section, sectionIndex) => (
          <FadeInUp key={section.title} delay={80 + sectionIndex * 40}>
            <MenuGlassSection title={section.title}>
              {section.links.map((link, index) => (
                <View key={`${section.title}-${link.label}`}>
                  {index > 0 ? <View style={{ height: 1, backgroundColor: colors.borderSubtle }} /> : null}
                  <MenuScreenLink
                    icon={link.icon}
                    label={link.label}
                    subtitle={link.subtitle}
                    onPress={() => link.onPress(ctx)}
                  />
                </View>
              ))}
            </MenuGlassSection>
          </FadeInUp>
        ))}

        <FadeInUp delay={320}>
          <MenuGlassSection title="Conta">
            <MenuScreenLink
              icon="bell"
              label={notificationUnreadCount > 0 ? `Central de alertas (${notificationUnreadCount})` : 'Central de alertas'}
              subtitle="Notificações operacionais"
              onPress={() => tabs?.navigate('NotificationsTab')}
            />
            <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
            <MenuScreenLink icon="right-from-bracket" label="Sair da conta" tone="danger" onPress={() => logout()} />
          </MenuGlassSection>
        </FadeInUp>

        <Text style={{ ...typography.caption, color: colors.textMuted, textAlign: 'center', marginTop: spacing.md }}>
          Emissão fiscal, PDV e configurações continuam no Gestão Hub web.
        </Text>

        <FieldBrandFooter appTitle="Despacho" companyName={bootstrap?.company_name} logoUrl={bootstrap?.logo_url} />
      </ScrollView>
    </SafeAreaView>
  );
}
