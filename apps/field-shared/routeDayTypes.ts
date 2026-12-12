export type RouteDayLeg = {
  from_visit_id?: string | null;
  to_visit_id?: string | null;
  distance_m: number;
  duration_s: number;
  /** Instrução resumida para UI de navegação */
  summary?: string | null;
};

export type RouteDayPayload = {
  date: string;
  visit_ids: string[];
  legs: RouteDayLeg[];
  /** Coordenadas da rota completa (lat/lng) */
  coordinates: { latitude: number; longitude: number }[];
  total_distance_m: number;
  total_duration_s: number;
};

export type SuggestOptimizePayload = {
  date: string;
  current_order: string[];
  suggested_order: string[];
  changed: boolean;
  metrics: {
    stops: number;
    with_coords: number;
    total_distance_m?: number;
    total_duration_s?: number;
    engine?: string;
  };
  missing_coords?: string[];
  usage?: { used: number; quota: number; remaining: number };
};
