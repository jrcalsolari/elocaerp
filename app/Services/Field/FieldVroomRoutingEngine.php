<?php

namespace App\Services\Field;

use App\Contracts\Field\FieldRoutingEngineInterface;
use App\Models\FieldTechnician;
use App\Support\Field\FieldLimits;
use App\Support\Field\FieldRoutingContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class FieldVroomRoutingEngine implements FieldRoutingEngineInterface
{
    public function __construct(
        private readonly FieldRoutingDepotResolver $depots,
        private readonly FieldOsrmTspRoutingEngine $fallbackTsp,
        private readonly FieldModuleRegistry $modules,
    ) {}

    public function supports(FieldRoutingContext $context): bool
    {
        if (! $context->advanced || ! $this->modules->isEnabled('routing_advanced')) {
            return false;
        }

        $url = config('field.vroom_url');

        return is_string($url) && $url !== '';
    }

    public function optimizeVisitOrder(Collection $visits, FieldRoutingContext $context): array
    {
        $technicianIds = $context->technicianIds !== []
            ? $context->technicianIds
            : array_filter([$context->technicianId]);

        if (count($technicianIds) > FieldLimits::ADVANCED_ROUTING_MAX_TECHNICIANS) {
            throw new RuntimeException('Limite de colaboradores excedido para roteirização avançada.');
        }

        if ($visits->count() > FieldLimits::ADVANCED_ROUTING_MAX_VISITS) {
            throw new RuntimeException('Limite de visitas excedido para roteirização avançada.');
        }

        $technicians = FieldTechnician::query()
            ->whereIn('id', $technicianIds)
            ->get()
            ->keyBy('id');

        $jobs = [];
        $missing = [];
        foreach ($visits as $visit) {
            $lat = $visit->address?->latitude;
            $lng = $visit->address?->longitude;
            if ($lat === null || $lng === null) {
                $missing[] = $visit->id;

                continue;
            }
            $jobs[] = [
                'id' => (int) crc32($visit->id),
                'location' => [(float) $lng, (float) $lat],
                'description' => $visit->id,
            ];
        }

        if ($jobs === []) {
            return $this->fallbackTsp->optimizeVisitOrder($visits, $context);
        }

        $vehicles = [];
        $vehicleIndexToTech = [];
        foreach ($technicianIds as $index => $techId) {
            $tech = $technicians->get($techId);
            if ($tech === null) {
                continue;
            }
            $start = $this->depots->resolveStart($context, $tech);
            $vehicle = ['id' => $index + 1];
            if ($start !== null) {
                $vehicle['start'] = [$start['lng'], $start['lat']];
                $end = $this->depots->resolveEnd($context, $tech);
                if ($end !== null) {
                    $vehicle['end'] = [$end['lng'], $end['lat']];
                }
            }
            $vehicles[] = $vehicle;
            $vehicleIndexToTech[$index + 1] = $techId;
        }

        if ($vehicles === []) {
            return $this->fallbackTsp->optimizeVisitOrder($visits, $context);
        }

        try {
            $response = Http::timeout(30)->post(rtrim((string) config('field.vroom_url'), '/'), [
                'vehicles' => $vehicles,
                'jobs' => $jobs,
            ]);

            if (! $response->successful()) {
                throw new RuntimeException('VROOM indisponível.');
            }

            $payload = $response->json();
            $routes = $payload['routes'] ?? [];
            $suggested = [];
            $assignments = [];
            $totalM = 0.0;
            $totalS = 0.0;

            foreach ($routes as $route) {
                $vehicleId = (int) ($route['vehicle'] ?? 0);
                $techId = $vehicleIndexToTech[$vehicleId] ?? null;
                foreach ($route['steps'] ?? [] as $step) {
                    if (($step['type'] ?? '') !== 'job') {
                        continue;
                    }
                    $jobId = (int) ($step['job'] ?? 0);
                    $visitId = $this->visitIdFromJobId($jobs, $jobId);
                    if ($visitId === null) {
                        continue;
                    }
                    $suggested[] = $visitId;
                    if ($techId !== null) {
                        $assignments[$visitId] = $techId;
                    }
                }
                $totalM += (float) ($route['distance'] ?? 0);
                $totalS += (float) ($route['duration'] ?? 0);
            }

            foreach ($visits as $visit) {
                if (! in_array($visit->id, $suggested, true)) {
                    $suggested[] = $visit->id;
                }
            }

            return [
                'suggested_order' => $suggested,
                'assignments' => $assignments,
                'metrics' => [
                    'total_distance_m' => round($totalM, 2),
                    'total_duration_s' => round($totalS, 2),
                    'engine' => 'vroom',
                ],
                'missing_coords' => $missing,
            ];
        } catch (\Throwable) {
            return $this->fallbackTsp->optimizeVisitOrder($visits, $context);
        }
    }

    /**
     * @param  list<array{id: int, description: string}>  $jobs
     */
    private function visitIdFromJobId(array $jobs, int $jobId): ?string
    {
        foreach ($jobs as $job) {
            if (($job['id'] ?? null) === $jobId) {
                return $job['description'] ?? null;
            }
        }

        return null;
    }
}
