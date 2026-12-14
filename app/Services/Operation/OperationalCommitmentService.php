<?php

namespace App\Services\Operation;

use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Models\CommercialDocument;
use App\Models\OperationalCommitment;
use App\Models\StatusDefinition;
use App\Services\Commercial\RentalDispatchOverdueDetector;
use Illuminate\Database\Eloquent\Builder;

class OperationalCommitmentService
{
    /**
     * @return Builder<OperationalCommitment>
     */
    public function listQuery(): Builder
    {
        return OperationalCommitment::query()
            ->with([
                'document:id,number,type,status,end_date',
                'document.customer.partner:id,name',
                'product:id,name,sku',
                'asset:id,serial_number,asset_tag,product_id',
            ]);
    }

    public function applySearch(Builder $query, string $search): void
    {
        $search = trim($search);

        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';

        $query->where(function (Builder $outer) use ($like) {
            $outer->where('status', 'like', $like)
                ->orWhere('commitment_type', 'like', $like)
                ->orWhereHas('document', fn (Builder $document) => $document->where('number', 'like', $like))
                ->orWhereHas('product', function (Builder $product) use ($like) {
                    $product->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like);
                })
                ->orWhereHas('asset', function (Builder $asset) use ($like) {
                    $asset->where('serial_number', 'like', $like)
                        ->orWhere('asset_tag', 'like', $like);
                });
        });
    }

    /**
     * @return array<string, array{count: int}>
     */
    public function summarize(Builder $baseQuery): array
    {
        return [
            'active' => $this->bucket($baseQuery, fn (Builder $query) => $query->where('status', 'active')),
            'awaiting_allocation' => $this->bucket($baseQuery, fn (Builder $query) => $this->scopeAwaitingAllocation($query)),
            'return_dependent' => $this->bucket($baseQuery, fn (Builder $query) => $this->scopeReturnDependent($query)),
            'completed' => $this->bucket($baseQuery, fn (Builder $query) => $query->where('status', 'completed')),
        ];
    }

    public function applyCardFilter(Builder $query, ?string $card): void
    {
        if ($card === null || $card === '') {
            return;
        }

        match ($card) {
            'active' => $query->where('status', 'active'),
            'awaiting_allocation' => $this->scopeAwaitingAllocation($query),
            'return_dependent' => $this->scopeReturnDependent($query),
            'completed' => $query->where('status', 'completed'),
            default => null,
        };
    }

    /**
     * Compromissos acompanham o fim do documento de origem: contrato concluído conclui as reservas,
     * cancelado/estornado cancela; contrato reaberto devolve as reservas concluídas para ativas.
     */
    public function syncWithOrigin(CommercialDocument $origin): void
    {
        $status = $origin->status instanceof \BackedEnum ? $origin->status->value : (string) $origin->status;
        [$from, $to] = match ($status) {
            'completed' => [['active'], 'completed'],
            'cancelled', 'reversed' => [['active', 'completed'], 'cancelled'],
            'draft' => [[], null],
            default => [['completed'], 'active'],
        };

        if ($to === null) {
            return;
        }

        OperationalCommitment::query()
            ->where('origin_document_id', $origin->getKey())
            ->whereIn('status', $from)
            ->get()
            ->each(fn (OperationalCommitment $commitment) => $commitment->update(['status' => $to]));
    }

    /**
     * QA2-COM-023: indicadores derivados da reserva ativa, sem mudar o status gravado. A disponibilidade já não conta
     * a reserva de locação vencida sem envio (QA2-COM-007/019) nem a de contrato encerrado (QA2-COM-015); a listagem
     * avisa o mesmo, para as telas contarem a mesma história.
     */
    public function withDerivedFlags(OperationalCommitment $commitment): OperationalCommitment
    {
        $document = $commitment->relationLoaded('document') ? $commitment->document : null;
        $isActive = $commitment->status === 'active';
        $isRental = $document !== null && $document->type === CommercialDocumentType::Rental;
        $originStatus = $document?->status instanceof \BackedEnum ? $document->status->value : (string) ($document?->status ?? '');

        $commitment->setAttribute(
            'expired_without_shipment',
            $isActive && $isRental && app(RentalDispatchOverdueDetector::class)->isExpiredWithoutShipment($document),
        );
        $commitment->setAttribute(
            'released_by_origin',
            $isActive && $isRental && in_array($originStatus, ['completed', 'cancelled', 'reversed'], true),
        );

        return $commitment;
    }

    public function loadForShow(OperationalCommitment $commitment): OperationalCommitment
    {
        return $commitment->load([
            'document:id,number,type,status',
            'document.customer.partner:id,name',
            'product:id,name,sku',
            'asset:id,serial_number,asset_tag,product_id',
            'asset.product:id,name',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, color: string, terminal: bool}>
     */
    public function kanbanStatuses(): array
    {
        $labels = $this->statusLabels();

        return [
            ['key' => 'active', 'label' => $labels['active'], 'color' => 'green', 'terminal' => false],
            ['key' => 'completed', 'label' => $labels['completed'], 'color' => 'indigo', 'terminal' => true],
            ['key' => 'cancelled', 'label' => $labels['cancelled'], 'color' => 'gray', 'terminal' => true],
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function statusOptions(): array
    {
        return collect($this->statusLabels())
            ->map(fn (string $name, string $id) => ['id' => $id, 'name' => $name])
            ->values()
            ->all();
    }

    /**
     * Reserva é commercial_documents type=reservation: os nomes vêm do catálogo de Status
     * da entidade Documento comercial, com o nome padrão quando a chave não está cadastrada.
     *
     * @return array{active: string, completed: string, cancelled: string}
     */
    private function statusLabels(): array
    {
        $defaults = ['active' => 'Ativo', 'completed' => 'Concluído', 'cancelled' => 'Cancelado'];
        $registered = StatusDefinition::query()
            ->where('entity_type', CommercialDocumentType::Reservation->statusEntityType()->value)
            ->whereIn('key', array_keys($defaults))
            ->pluck('label', 'key');

        foreach ($defaults as $key => $label) {
            $defaults[$key] = (string) ($registered[$key] ?? $label);
        }

        return $defaults;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function commitmentTypeOptions(): array
    {
        return collect(CommitmentType::cases())
            ->map(fn (CommitmentType $type) => ['id' => $type->value, 'name' => $type->label()])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function availabilityTypeOptions(): array
    {
        return collect(AvailabilityType::cases())
            ->map(fn (AvailabilityType $type) => ['id' => $type->value, 'name' => $type->label()])
            ->values()
            ->all();
    }

    /**
     * Itens aguardando alocação — compromisso sem S/N (docs/07).
     *
     * @param  Builder<OperationalCommitment>  $query
     * @return Builder<OperationalCommitment>
     */
    private function scopeAwaitingAllocation(Builder $query): Builder
    {
        return $query
            ->where('status', 'active')
            ->whereNull('asset_id');
    }

    /**
     * Reservas dependentes de retorno — disponibilidade projetada (docs/07).
     *
     * @param  Builder<OperationalCommitment>  $query
     * @return Builder<OperationalCommitment>
     */
    private function scopeReturnDependent(Builder $query): Builder
    {
        return $query
            ->where('status', 'active')
            ->where('commitment_type', CommitmentType::Rental->value);
    }

    /**
     * @param  Builder<OperationalCommitment>  $baseQuery
     * @param  callable(Builder<OperationalCommitment>): Builder<OperationalCommitment>  $scope
     * @return array{count: int}
     */
    private function bucket(Builder $baseQuery, callable $scope): array
    {
        $query = $scope(clone $baseQuery);

        return [
            'count' => (int) $query->count(),
        ];
    }
}
