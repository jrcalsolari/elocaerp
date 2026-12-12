import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { MapContainer, Marker, Polyline, Popup, TileLayer, useMap } from 'react-leaflet';
import { useEffect, useMemo } from 'react';

const DEFAULT_CENTER = { lat: -23.5505, lng: -46.6333 };

function position(lat, lng) {
    const latitude = Number(lat);
    const longitude = Number(lng);
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
        return null;
    }

    return { lat: latitude, lng: longitude };
}

function siteIcon() {
    return L.divIcon({
        className: '',
        html: '<span class="flex h-8 w-8 items-center justify-center rounded-full border-2 border-white bg-indigo-600 shadow-lg"><span class="h-2.5 w-2.5 rounded-full bg-white"></span></span>',
        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -30],
    });
}

function technicianIcon() {
    return L.divIcon({
        className: '',
        html: '<span class="flex h-9 w-9 items-center justify-center rounded-full border-2 border-white bg-emerald-600 shadow-lg"><span class="text-[10px] font-bold text-white">T</span></span>',
        iconSize: [36, 36],
        iconAnchor: [18, 36],
        popupAnchor: [0, -32],
    });
}

function MapViewport({ sitePoints, technicianPoint, trail }) {
    const map = useMap();

    useEffect(() => {
        const coords = [
            ...sitePoints.map((p) => [p.lat, p.lng]),
            ...trail.map((p) => [p.lat, p.lng]),
            ...(technicianPoint ? [[technicianPoint.lat, technicianPoint.lng]] : []),
        ];

        if (coords.length === 0) {
            map.setView([DEFAULT_CENTER.lat, DEFAULT_CENTER.lng], 10);

            return;
        }

        if (coords.length === 1) {
            map.setView(coords[0], 14);

            return;
        }

        map.fitBounds(L.latLngBounds(coords), { padding: [48, 48], maxZoom: 15 });
    }, [map, sitePoints, technicianPoint, trail]);

    return null;
}

export default function FieldPublicTrackingMap({ visits = [], technicianLocation = null, technicianTrail = [] }) {
    const sitePoints = useMemo(
        () =>
            visits
                .map((visit) => {
                    const pos = position(visit.latitude, visit.longitude);
                    if (!pos) {
                        return null;
                    }

                    return { ...pos, sequence: visit.sequence, address_label: visit.address_label };
                })
                .filter(Boolean),
        [visits],
    );

    const technicianPoint = useMemo(() => {
        if (!technicianLocation) {
            return null;
        }

        return position(technicianLocation.latitude, technicianLocation.longitude);
    }, [technicianLocation]);

    const trail = useMemo(
        () =>
            technicianTrail
                .map((point) => position(point.latitude, point.longitude))
                .filter(Boolean),
        [technicianTrail],
    );

    const initialCenter = sitePoints[0] ?? technicianPoint ?? DEFAULT_CENTER;

    return (
        <div className="relative overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-900">
            <MapContainer
                center={[initialCenter.lat, initialCenter.lng]}
                zoom={12}
                scrollWheelZoom
                className="z-0 h-full min-h-[280px] w-full"
            >
                <TileLayer
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                />
                <MapViewport sitePoints={sitePoints} technicianPoint={technicianPoint} trail={trail} />
                {trail.length > 1 ? (
                    <Polyline
                        positions={trail.map((point) => [point.lat, point.lng])}
                        pathOptions={{ color: '#059669', weight: 4, opacity: 0.9 }}
                    />
                ) : null}
                {sitePoints.map((point) => (
                    <Marker key={`site-${point.sequence}`} position={[point.lat, point.lng]} icon={siteIcon()}>
                        <Popup>
                            <p className="text-sm font-medium">Visita {point.sequence}</p>
                            {point.address_label ? <p className="text-xs text-slate-600">{point.address_label}</p> : null}
                        </Popup>
                    </Marker>
                ))}
                {technicianPoint ? (
                    <Marker position={[technicianPoint.lat, technicianPoint.lng]} icon={technicianIcon()}>
                        <Popup>
                            <p className="text-sm font-medium">
                                {technicianLocation?.technician_name ?? 'Técnico'}
                            </p>
                            <p className="text-xs text-slate-600">Última posição registrada</p>
                        </Popup>
                    </Marker>
                ) : null}
            </MapContainer>
        </div>
    );
}
