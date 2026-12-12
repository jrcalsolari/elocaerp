# Field — Roteirização (OSRM + VROOM)

Documento de referência para roteirização Field no Gestão Hub (paridade funcional Field Control CMP-011, benchmark Auvo itens 4/7/18).

## Arquitetura

- **`FieldRoutingOrchestrator`**: único entry point (`preview` / `apply`) + cota mensal.
- **`FieldOsrmTspRoutingEngine`**: TSP 1 veículo via matriz OSRM (`/table/v1`) + vizinho mais próximo; fallback Haversine.
- **`FieldVroomRoutingEngine`**: VRP multi-técnico quando `routing_advanced` + `FIELD_VROOM_URL` configurado.
- **`FieldDirectionsService`**: geometria e pernas (`/route/v1`) para km/tempo na prévia e navegação mobile.
- **Depósito (origem)**: ponto base do técnico (`base_*`), última posição GPS ou coordenadas custom na UI.

## API web (tenant autenticado)

| Rota | Uso |
|------|-----|
| `POST field/routing/preview` | Prévia ordem + métricas + consumo de cota |
| `POST field/routing/apply` | Persiste `sequence` (e `responsible_technician_id` se VROOM) |
| `GET field/routing/usage` | Uso mensal |
| `POST field/routing/suggest-assign` | Técnico mais próximo de uma visita (OSRM table) |

## API mobile

- `POST field/mobile/agenda/suggest-optimize` — delega ao orchestrator.
- `GET field/mobile/agenda/day-route` — usa ponto base quando `origin_lat/lng` omitidos.
- `POST field/mobile/dispatch/optimize` — apply direto; `preview_only=1` para prévia; `advanced=1` + `technician_ids[]` para VROOM.

## Variáveis de ambiente

```env
FIELD_OSRM_BASE_URL=https://router.project-osrm.org
FIELD_VROOM_URL=
```

### Sail (dev)

Serviço OSRM regional (opcional no `compose.yaml`):

```yaml
osrm:
  image: ghcr.io/project-osrm/osrm-backend:latest
  ports:
    - '5000:5000'
  # Pré-processar extract .osrm para região desejada — ver documentação OSRM.
```

Apontar `FIELD_OSRM_BASE_URL=http://osrm:5000` dentro do container Laravel.

VROOM (R2): container `vroom` expondo HTTP na porta configurada em `FIELD_VROOM_URL`.

## UI

- Wizard 3 passos: Mapa / Calendário / Painel de controle (`RouteOptimizerWizard.jsx`).
- Histórico: Gantt simplificado, alerta GPS impreciso (>15% pontos >50 m), km planejado vs `traveled_km`.

## Cotas

Chave tenant `field.routing.usage.{Y-m}` — limite `FieldLimits::SIMPLE_ROUTING_MONTHLY_QUOTA` (500).

## Realtime

Evento `FieldRouteOptimized` → canal `tenant.{id}.lists` (`.field.route.optimized`).
