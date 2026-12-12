import { View } from 'react-native';
import { stopNumberForVisit } from '../visitRouteOrder';
import type { VisitListItem } from './VisitCard';
import { VisitBookingRow } from './VisitBookingRow';

type Props = {
  visits: VisitListItem[];
  onPressVisit: (visitId: string) => void;
  onNavigateVisit?: (visitId: string) => void;
  highlightNextId?: string | null;
  dimCompleted?: boolean;
};

/** Timeline vertical densa — paradas numeradas na ordem da rota. */
export function DayRouteTimeline({
  visits,
  onPressVisit,
  onNavigateVisit,
  highlightNextId,
  dimCompleted = true,
}: Props) {
  return (
    <View>
      {visits.map((visit, index) => {
        const isNext = highlightNextId != null && visit.id === highlightNextId;
        const dimmed = dimCompleted && (visit.status === 'completed' || visit.status === 'cancelled');
        return (
          <VisitBookingRow
            key={visit.id}
            visit={visit}
            stopNumber={stopNumberForVisit(visit, index)}
            isNext={isNext}
            isLast={index === visits.length - 1}
            dimmed={dimmed}
            onPress={() => onPressVisit(visit.id)}
            onOpenMaps={onNavigateVisit ? () => onNavigateVisit(visit.id) : undefined}
          />
        );
      })}
    </View>
  );
}
