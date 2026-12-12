export type OsmMapPin = {
  id: string;
  latitude: number;
  longitude: number;
  label: string;
  color: string;
  stop: number;
};

export function buildOsmMapHtml(options: {
  latitude: number;
  longitude: number;
  latitudeDelta: number;
  pins: OsmMapPin[];
  route: Array<{ latitude: number; longitude: number }>;
  routeColor: string;
  user: { latitude: number; longitude: number } | null;
}): string {
  const zoom = Math.max(4, Math.min(17, Math.round(Math.log2(360 / Math.max(options.latitudeDelta, 0.002)))));
  const payload = JSON.stringify({
    center: [options.latitude, options.longitude],
    zoom,
    pins: options.pins,
    route: options.route.map((point) => [point.latitude, point.longitude]),
    routeColor: options.routeColor,
    user: options.user ? [options.user.latitude, options.user.longitude] : null,
  });

  return `<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" />
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<style>
  html, body, #map { height: 100%; margin: 0; background: #e7eef6; }
  .pin {
    width: 28px; height: 28px; border-radius: 14px; border: 2px solid #fff;
    color: #fff; font: 700 13px sans-serif; display: flex; align-items: center; justify-content: center;
    box-shadow: 0 2px 6px rgba(15,23,42,.35);
  }
</style>
</head>
<body>
<div id="map"></div>
<script>
  const data = ${payload};
  const map = L.map('map', { zoomControl: false }).setView(data.center, data.zoom);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap'
  }).addTo(map);
  if (data.route.length >= 2) {
    L.polyline(data.route, { color: data.routeColor, weight: 5, opacity: 0.92 }).addTo(map);
  }
  data.pins.forEach((pin) => {
    const icon = L.divIcon({
      className: '',
      html: '<div class="pin" style="background:' + pin.color + '">' + pin.stop + '</div>',
      iconSize: [28, 28],
      iconAnchor: [14, 14],
    });
    L.marker([pin.latitude, pin.longitude], { icon }).addTo(map).on('click', () => {
      window.ReactNativeWebView.postMessage(JSON.stringify({ id: pin.id }));
    });
  });
  if (data.user) {
    L.circleMarker(data.user, { radius: 7, color: '#fff', weight: 2, fillColor: '#2563eb', fillOpacity: 1 }).addTo(map);
  }
  if (data.pins.length || data.user || data.route.length) {
    const bounds = [];
    data.pins.forEach((pin) => bounds.push([pin.latitude, pin.longitude]));
    data.route.forEach((point) => bounds.push(point));
    if (data.user) bounds.push(data.user);
    if (bounds.length > 1) map.fitBounds(bounds, { padding: [48, 48] });
  }
</script>
</body>
</html>`;
}
