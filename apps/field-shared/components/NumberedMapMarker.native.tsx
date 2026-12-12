import { Text, View } from 'react-native';
import { Marker } from 'react-native-maps';
import type { GeoCoord } from '../mapGeo';
import { colors, typography } from '../theme/tokens';

type Props = {
  coordinate: GeoCoord;
  stopNumber: number;
  title?: string;
  description?: string;
  pinColor?: string;
  onPress?: () => void;
};

export function NumberedMapMarker({ coordinate, stopNumber, title, description, pinColor, onPress }: Props) {
  return (
    <Marker coordinate={coordinate} title={title} description={description} pinColor={pinColor} onPress={onPress}>
      <View
        style={{
          width: 32,
          height: 32,
          borderRadius: 16,
          backgroundColor: colors.ink,
          borderWidth: 2,
          borderColor: '#fff',
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        <Text style={{ ...typography.caption, fontWeight: '700', color: '#fff', fontSize: 13 }}>{stopNumber}</Text>
      </View>
    </Marker>
  );
}
