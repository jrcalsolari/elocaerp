<?php

namespace App\Ai\Capabilities\Audit\Checks;

use App\Ai\Capabilities\Audit\AuditCheck;
use App\Ai\Capabilities\Audit\AuditResult;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use App\Models\CommercialDocument;
use App\Services\Operation\RentalOperationalStatusService;

/**
 * Locações encerradas ou canceladas cujo saldo físico (envios − retornos) mostra equipamento ainda com o cliente:
 * equipamento fora sem contrato vigente.
 */
class ClosedRentalWithEquipmentOutCheck implements AuditCheck
{
    use ScopesProbeQueries;

    private const MAX_DOCUMENTS = 100;

    public function __construct(private readonly RentalOperationalStatusService $operational) {}

    public function key(): string
    {
        return 'audit.closed_rental_equipment_out';
    }

    public function label(): string
    {
        return 'Equipamento com o cliente sem contrato vigente';
    }

    public function permission(): string
    {
        return 'commercial.rentals.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['rental', null], true))
            || $scope->domain === CapabilityScope::DOMAIN_PRODUCTS;
    }

    public function run(CapabilityScope $scope): AuditResult
    {
        $ids = $this->table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('type', 'rental')
            ->whereIn('status', ['cancelled', 'completed'])
            ->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_documents as movements')
                ->whereColumn('movements.origin_document_id', 'commercial_documents.id')
                ->where('movements.type', 'shipment')
                ->whereNull('movements.deleted_at'))
            ->when($scope->recordId('commercial_document'), fn ($query, $id) => $query->where('id', $id))
            ->tap(fn ($query) => $this->scopeBranches($query, 'branch_id'))
            ->orderByDesc('updated_at')
            ->limit(self::MAX_DOCUMENTS)
            ->pluck('id');

        $offenders = CommercialDocument::query()
            ->whereIn('id', $ids)
            ->get()
            ->filter(fn (CommercialDocument $rental) => (float) $this->operational->progress($rental)['in_possession'] > 0.0001);

        if ($offenders->isEmpty()) {
            return AuditResult::passed($this, 'Nenhuma locação encerrada ou cancelada tem equipamento ainda com o cliente.');
        }

        return AuditResult::failed(
            $this,
            "{$offenders->count()} locação(ões) encerrada(s)/cancelada(s) com equipamento enviado e não devolvido.",
            'high',
            $offenders->count(),
            $offenders->map(fn (CommercialDocument $rental) => ['entity_type' => 'commercial_document', 'id' => $rental->id, 'label' => "Locação {$rental->number}"])->values()->all(),
        );
    }
}
