import type { GeoCoord } from '../mapGeo';

type Props = {
  coordinate: GeoCoord;
  stopNumber: number;
  title?: string;
  description?: string;
  pinColor?: string;
  onPress?: () => void;
};

/** Web stub — map markers are native-only. */
export function NumberedMapMarker(_props: Props) {
  return null;
}
