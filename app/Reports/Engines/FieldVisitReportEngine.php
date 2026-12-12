<?php

namespace App\Reports\Engines;

use App\Enums\FieldVisitStatus;
use App\Models\FieldVisit;
use App\Models\PartnerAddress;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\FieldVisitTqlFields;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FieldVisitReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'field_visit';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = FieldVisit::query()
            ->with([
                'serviceOrder:id,number,branch_id,partner_address_id',
                'serviceOrder.branch:id,name',
                'serviceOrder.parties' => fn ($q) => $q->where('role', 'customer')->with('partner:id,name'),
                'responsibleTechnician.partner:id,name',
                'activityType:id,name',
                'address:id,street,number,city,state',
                'secondaryTechnicians.partner:id,name',
                'returnOfVisit:id,sequence',
            ])
            ->whereNull('archived_at');

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('scheduled_at', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('scheduled_at', '<=', $filters['date_to']);
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $technicianIds = $filters['technician_id'] ?? [];
        if (! is_array($technicianIds)) {
            $technicianIds = [$technicianIds];
        }
        $technicianIds = array_filter($technicianIds);
        if ($technicianIds !== []) {
            $query->whereIn('responsible_technician_id', $technicianIds);
        }

        $branchIds = $filters['branch_ids'] ?? [];
        if ($branchIds === [] && filled($filters['branch_id'] ?? null)) {
            $branchIds = [$filters['branch_id']];
        }
        if ($branchIds !== []) {
            $query->whereHas('serviceOrder', fn (Builder $q) => $q->whereIn('branch_id', $branchIds));
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', FieldVisitTqlFields::definitions());

        $totalCount = (clone $query)->count();

        $this->applyReportQuerySort($query, $definition, $filters, 'scheduled_at', 'desc');

        $visits = $query->limit((int) ($filters['per_page'] ?? 500))->get();

        $rows = $visits->map(fn (FieldVisit $visit) => $this->mapVisitRow($visit))->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => $totalCount],
            $filters,
            ['totalRows' => $totalCount],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function mapVisitRow(FieldVisit $visit): array
    {
        $order = $visit->serviceOrder;
        $customer = $order?->parties->first()?->partner?->name;

        return [
            'branch' => $order?->branch?->name,
            'customer' => $customer,
            'service_address' => $this->formatAddress($visit->address),
            'scheduled_at' => $this->formatDateTime($visit->scheduled_at),
            'signed_at' => $this->formatDateTime($visit->signed_at),
            'service_order' => $order?->number,
            'sequence' => $visit->sequence,
            'status' => $visit->status,
            'technician' => $visit->responsibleTechnician?->partner?->name,
            'secondary_technicians' => $visit->secondaryTechnicians
                ->map(fn ($tech) => $tech->partner?->name)
                ->filter()
                ->implode('; '),
            'activity_type' => $visit->activityType?->name,
            'sla_dispatch_due_at' => $this->formatDateTime($visit->sla_dispatch_due_at),
            'sla_on_site_due_at' => $this->formatDateTime($visit->sla_on_site_due_at),
            'sla_dispatch_ok' => $this->slaOkLabel($visit->sla_dispatch_due_at, $visit, false),
            'sla_on_site_ok' => $this->slaOkLabel($visit->sla_on_site_due_at, $visit, true),
            'impediment_notes' => $visit->impediment_notes
                ? mb_substr((string) $visit->impediment_notes, 0, 120)
                : null,
            'delivery_received_at' => $this->formatDateTime($visit->delivery_received_at),
            'delivery_viewed_at' => $this->formatDateTime($visit->delivery_viewed_at),
            'has_signature' => ($visit->signed_at !== null || filled($visit->customer_signature)) ? 'Sim' : 'Não',
            'return_of_sequence' => $visit->returnOfVisit?->sequence,
            'traveled_km' => $visit->traveled_km !== null ? number_format((float) $visit->traveled_km, 2, ',', '.') : null,
        ];
    }

    private function formatAddress(?PartnerAddress $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $parts = array_filter([
            trim(($address->street ?? '').' '.($address->number ?? '')),
            $address->city,
            $address->state,
        ]);

        return $parts !== [] ? implode(' — ', $parts) : null;
    }

    private function slaOkLabel(mixed $dueAt, FieldVisit $visit, bool $onSite): ?string
    {
        if ($dueAt === null) {
            return null;
        }

        $due = Carbon::parse($dueAt);
        $terminal = FieldVisitStatus::tryFrom((string) $visit->status)?->isTerminal() ?? false;

        if ($onSite) {
            if ($visit->status !== FieldVisitStatus::Completed->value) {
                return now()->lte($due) ? 'Sim' : 'Não';
            }

            $ref = $visit->signed_at ?? $visit->updated_at;

            return $ref && Carbon::parse($ref)->lte($due) ? 'Sim' : 'Não';
        }

        if ($terminal) {
            $ref = $visit->signed_at ?? $visit->updated_at;

            return $ref && Carbon::parse($ref)->lte($due) ? 'Sim' : 'Não';
        }

        return now()->lte($due) ? 'Sim' : 'Não';
    }
}
