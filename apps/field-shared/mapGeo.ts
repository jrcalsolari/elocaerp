export type GeoCoord = { latitude: number; longitude: number };

export function hasGeoCoord(lat?: number | null, lng?: number | null): boolean {
  return lat != null && lng != null && Number.isFinite(lat) && Number.isFinite(lng);
}

export function mapsQueryUrl(coord: GeoCoord): string {
  return `https://www.google.com/maps/search/?api=1&query=${coord.latitude},${coord.longitude}`;
}

export function visitCoord(visit: { latitude?: number | null; longitude?: number | null }): GeoCoord | null {
  if (!hasGeoCoord(visit.latitude, visit.longitude)) {
    return null;
  }
  return { latitude: visit.latitude as number, longitude: visit.longitude as number };
}

/** Região inicial para MapView (latitude/longitude deltas). */
export function regionFromPoints(points: GeoCoord[], fallback: GeoCoord = { latitude: -23.5505, longitude: -46.6333 }) {
  if (points.length === 0) {
    return {
      ...fallback,
      latitudeDelta: 0.08,
      longitudeDelta: 0.08,
    };
  }
  if (points.length === 1) {
    return {
      ...points[0],
      latitudeDelta: 0.04,
      longitudeDelta: 0.04,
    };
  }
  let minLat = points[0].latitude;
  let maxLat = points[0].latitude;
  let minLng = points[0].longitude;
  let maxLng = points[0].longitude;
  for (const p of points) {
    minLat = Math.min(minLat, p.latitude);
    maxLat = Math.max(maxLat, p.latitude);
    minLng = Math.min(minLng, p.longitude);
    maxLng = Math.max(maxLng, p.longitude);
  }
  const latDelta = Math.max(0.02, (maxLat - minLat) * 1.4);
  const lngDelta = Math.max(0.02, (maxLng - minLng) * 1.4);
  return {
    latitude: (minLat + maxLat) / 2,
    longitude: (minLng + maxLng) / 2,
    latitudeDelta: latDelta,
    longitudeDelta: lngDelta,
  };
}
