import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { MapContainer, Marker, Popup, TileLayer, useMap } from 'react-leaflet';
import { useEffect, useMemo } from 'react';

const DEFAULT_CENTER = { lat: -23.5505, lng: -46.6333 };

function visitPosition(visit) {
    const lat = Number(visit.latitude);
    const lng = Number(visit.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
        return null;
    }

    return { lat, lng };
}

function pinIcon(active) {
    return L.divIcon({
        className: '',
        html: `<span class="flex h-8 w-8 items-center justify-center rounded-full border-2 border-white shadow-lg ${
            active ? 'bg-violet-600 ring-2 ring-violet-300' : 'bg-indigo-600'
        }"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" class="h-3.5 w-3.5 fill-white" aria-hidden="true"><path d="M215.7 499.2C267 435 384 279.4 384 192C384 86 298 0 192 0S0 86 0 192c0 87.4 117 243 168.3 307.2c12.3 15.3 35.1 15.3 47.4 0zM192 256c-35.3 0-64-28.7-64-64s28.7-64 64-64s64 28.7 64 64s-28.7 64-64 64z"/></svg></span>`,
        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -30],
    });
}

function technicianPinIcon() {
    return L.divIcon({
        className: '',
        html: `<span class="flex h-9 w-9 items-center justify-center rounded-full border-2 border-white bg-emerald-600 shadow-lg ring-2 ring-emerald-300/80"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" class="h-4 w-4 fill-white" aria-hidden="true"><path d="M224 256A128 128 0 1 0 224 0a128 128 0 1 0 0 256zm-45.7 48C79.8 304 0 383.8 0 482.3 0 498.7 13.3 512 29.7 512H418.3c16.4 0 29.7-13.3 29.7-29.7 0-98.5-79.8-178.3-178.3-178.3H178.3z"/></svg></span>`,
        iconSize: [36, 36],
        iconAnchor: [18, 36],
        popupAnchor: [0, -32],
    });
}

function technicianPosition(tech) {
    const lat = Number(tech.latitude);
    const lng = Number(tech.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
        return null;
    }

    return { lat, lng };
}

function MapViewport({ points, technicianLocations, selectedVisitId }) {
    const map = useMap();

    useEffect(() => {
        if (selectedVisitId) {
            const target = points.find((p) => p.id === selectedVisitId);
            const pos = target ? visitPosition(target) : null;
            if (pos) {
                map.flyTo([pos.lat, pos.lng], Math.max(map.getZoom(), 14), { duration: 0.6 });
            }

            return;
        }

        const coords = [
            ...points.map((visit) => visitPosition(visit)).filter(Boolean),
            ...technicianLocations.map((tech) => technicianPosition(tech)).filter(Boolean),
        ];

        if (coords.length === 0) {
            map.setView([DEFAULT_CENTER.lat, DEFAULT_CENTER.lng], 10);

            return;
        }

        const bounds = L.latLngBounds(coords.map((pos) => [pos.lat, pos.lng]));
        map.fitBounds(bounds, { padding: [56, 56], maxZoom: 15 });
    }, [map, points, technicianLocations, selectedVisitId]);

    return null;
}

export default function FieldDispatchMap({
    visits = [],
    technicianLocations = [],
    selectedVisitId = null,
    onSelectVisit,
    className = '',
}) {
    const mappable = useMemo(
        () => visits.filter((visit) => visitPosition(visit) != null),
        [visits],
    );

    const initialCenter = useMemo(() => {
        if (mappable.length === 0) {
            return [DEFAULT_CENTER.lat, DEFAULT_CENTER.lng];
        }
        const pos = visitPosition(mappable[0]);

        return [pos.lat, pos.lng];
    }, [mappable]);

    return (
        <div className={`relative overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-900 ${className}`}>
            <MapContainer
                center={initialCenter}
                zoom={12}
                scrollWheelZoom
                className="z-0 h-full min-h-[360px] w-full"
            >
                <TileLayer
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                />
                <MapViewport
                    points={mappable}
                    technicianLocations={technicianLocations}
                    selectedVisitId={selectedVisitId}
                />
                {technicianLocations.map((tech) => {
                    const pos = technicianPosition(tech);
                    if (!pos) {
                        return null;
                    }

                    return (
                        <Marker
                            key={`tech-${tech.field_technician_id}`}
                            position={[pos.lat, pos.lng]}
                            icon={technicianPinIcon()}
                            zIndexOffset={500}
                        >
                            <Popup>
                                <div className="min-w-[10rem] space-y-1 text-sm">
                                    <p className="font-semibold text-gray-900">
                                        {tech.technician_name ?? 'Colaborador'}
                                    </p>
                                    <p className="text-xs text-emerald-700">Posição atual (app)</p>
                                    {tech.recorded_at ? (
                                        <p className="text-xs text-gray-500">
                                            {new Date(tech.recorded_at).toLocaleString('pt-BR')}
                                        </p>
                                    ) : null}
                                </div>
                            </Popup>
                        </Marker>
                    );
                })}
                {mappable.map((visit) => {
                    const pos = visitPosition(visit);
                    const active = visit.id === selectedVisitId;

                    return (
                        <Marker
                            key={visit.id}
                            position={[pos.lat, pos.lng]}
                            icon={pinIcon(active)}
                            eventHandlers={{
                                click: () => onSelectVisit?.(visit.id),
                            }}
                        >
                            <Popup>
                                <div className="min-w-[10rem] space-y-1 text-sm">
                                    <p className="font-semibold text-gray-900">
                                        O.S. {visit.service_order_number ?? '—'}
                                    </p>
                                    <p className="text-xs text-gray-600">
                                        Visita #{visit.sequence ?? '—'} · {visit.technician_name ?? 'Sem responsável'}
                                    </p>
                                    {visit.address_label ? (
                                        <p className="text-xs text-gray-500">{visit.address_label}</p>
                                    ) : null}
                                </div>
                            </Popup>
                        </Marker>
                    );
                })}
            </MapContainer>
            {mappable.length === 0 && technicianLocations.length === 0 ? (
                <div className="pointer-events-none absolute inset-0 flex items-center justify-center bg-white/70 p-6 text-center dark:bg-gray-900/70">
                    <p className="max-w-xs text-sm text-gray-600 dark:text-gray-300">
                        Nenhuma visita com coordenadas no período e nenhum colaborador com GPS recente. Geocodifique
                        endereços em Parceiros e confirme o app Campo enviando localização.
                    </p>
                </div>
            ) : null}
        </div>
    );
}
