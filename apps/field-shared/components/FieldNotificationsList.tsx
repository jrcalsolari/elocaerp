import { useMemo } from 'react';
import { RefreshControl, SectionList, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Animated, { useAnimatedScrollHandler, useSharedValue } from 'react-native-reanimated';
import type { FieldNotificationItem } from '../fieldNotifications';
import { groupNotificationsByDay, translateNotificationBody } from '../fieldNotifications';
import { useHeroRefreshPulse } from '../hooks/useHeroRefreshPulse';
import { tabBarContentPaddingBottom } from '../navigation/floatingTabBarStyles';
import { colors, spacing, typography } from '../theme/tokens';
import { EmptyState } from './EmptyState';
import { FadeInUp } from './FadeInUp';
import { NotificationRow } from './NotificationRow';
import { NotificationsInboxHero } from './NotificationsInboxHero';
import { VisitListSkeleton } from './Skeleton';

const AnimatedSectionList = Animated.createAnimatedComponent(SectionList<FieldNotificationItem>);

type Props = {
  items: FieldNotificationItem[];
  loading: boolean;
  refreshing: boolean;
  error?: string;
  accentColor?: string;
  emptyMessage: string;
  onRefresh: () => void;
  onOpen: (item: FieldNotificationItem) => void;
  onMarkAllRead?: () => void;
};

export function FieldNotificationsList({
  items,
  loading,
  refreshing,
  error,
  accentColor = colors.primary,
  emptyMessage,
  onRefresh,
  onOpen,
  onMarkAllRead,
}: Props) {
  const insets = useSafeAreaInsets();
  const heroPulse = useHeroRefreshPulse(refreshing);
  const scrollY = useSharedValue(0);
  const onScroll = useAnimatedScrollHandler((event) => {
    scrollY.value = event.contentOffset.y;
  });

  const unread = items.filter((i) => i.unread).length;
  const sections = useMemo(() => groupNotificationsByDay(items), [items]);

  const listHeader = (
    <FadeInUp key={heroPulse}>
      <NotificationsInboxHero
        unread={unread}
        total={items.length}
        accentColor={accentColor}
        scrollY={scrollY}
        onMarkAllRead={unread > 0 ? onMarkAllRead : undefined}
      />
    </FadeInUp>
  );

  if (loading && items.length === 0) {
    return (
      <View style={{ flex: 1, padding: spacing.md, paddingTop: insets.top + spacing.md }}>
        {listHeader}
        <VisitListSkeleton rows={3} />
      </View>
    );
  }

  return (
    <AnimatedSectionList
      sections={sections}
      keyExtractor={(item) => item.id}
      onScroll={onScroll}
      scrollEventThrottle={16}
      stickySectionHeadersEnabled={false}
      contentContainerStyle={{
        paddingHorizontal: spacing.md,
        paddingTop: insets.top + spacing.md,
        paddingBottom: tabBarContentPaddingBottom,
        flexGrow: 1,
      }}
      ListHeaderComponent={listHeader}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={accentColor} />}
      renderSectionHeader={({ section: { title } }) => (
        <Text
          style={{
            ...typography.caption,
            color: colors.textMuted,
            textTransform: 'uppercase',
            letterSpacing: 1.1,
            marginTop: spacing.md,
            marginBottom: spacing.sm,
            marginLeft: spacing.xs,
          }}
        >
          {title}
        </Text>
      )}
      renderItem={({ item, index }) => (
        <FadeInUp delay={Math.min(index, 8) * 28}>
          <NotificationRow
            title={item.title}
            body={translateNotificationBody(item.body)}
            createdAt={item.created_at}
            unread={item.unread}
            accentColor={accentColor}
            onPress={() => onOpen(item)}
          />
        </FadeInUp>
      )}
      ListEmptyComponent={
        <EmptyState title="Nenhum alerta" message={error || emptyMessage} icon="bell" />
      }
    />
  );
}
