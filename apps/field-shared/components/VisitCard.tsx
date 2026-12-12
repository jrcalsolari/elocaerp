import type { ViewStyle } from 'react-native';
import { VisitBookingRow } from './VisitBookingRow';

export type VisitListItem = {
  id: string;
  status: string;
  sequence?: number | null;
  scheduled_at?: string | null;
  service_order?: { number?: string | null } | null;
  client_name?: string | null;
  activity_type?: { name?: string | null; color?: string | null } | null;
  address_label?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  technician_name?: string | null;
};

type Props = {
  visit: VisitListItem;
  onPress: () => void;
  style?: ViewStyle;
  isNext?: boolean;
  isLast?: boolean;
  dimmed?: boolean;
};

/** Alias — delega para `VisitBookingRow`. */
export function VisitCard({ visit, onPress, style, isNext, isLast, dimmed }: Props) {
  return (
    <VisitBookingRow visit={visit} onPress={onPress} style={style} isNext={isNext} isLast={isLast} dimmed={dimmed} />
  );
}
