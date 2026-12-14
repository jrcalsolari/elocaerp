<?php

namespace App\Support\Export;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Status\StatusDefinitionJoin;
use App\Support\Tql\ListCommercialDocumentTqlFields;
use App\Support\Tql\TqlRelationValues;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class CommercialDocumentListExportHandler implements CatalogListExportHandler
{
    /**
     * @param  array<int, array{key: string, label: string}>  $columns
     */
    public function __construct(
        private readonly CommercialDocumentType $documentType,
        private readonly string $key,
        private readonly string $title,
        private readonly string $filenamePrefix,
        private readonly ?string $permission,
        private readonly array $columns,
        private readonly SimpleFieldQlService $tql,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function filenamePrefix(): string
    {
        return $this->filenamePrefix;
    }

    public function permission(): ?string
    {
        return $this->permission;
    }

    public function availableColumns(): array
    {
        return $this->columns;
    }

    public function buildQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = CommercialDocument::query()
            ->where('type', $this->documentType->value)
            ->with(['parties.partner', 'branch:id,name', 'warehouse:id,name', 'salesChannel:id,name'])
            ->orderByDesc('created_at');

        // QA2-X-013: a situação sai com o nome cadastrado em status_definitions (o mesmo da tela), não com a chave.
        StatusDefinitionJoin::addLabelSelect($query, $this->documentType->statusEntityType());

        if (! $applyListFilters) {
            return $query;
        }

        CommercialDocumentListSearch::apply($query, $request);

        $fields = TqlRelationValues::enrichCommercialDocumentFields(
            ListCommercialDocumentTqlFields::definitions($this->documentType),
        );

        AppliesEntityListFilters::apply($query, $request, $fields, $this->tql, []);

        return $query;
    }

    public function mapRow(object $record, array $selectedColumnKeys): array
    {
        /** @var CommercialDocument $record */
        $row = [];

        foreach ($selectedColumnKeys as $key) {
            $row[$key] = match ($key) {
                'customer' => $this->partyName($record, ['customer', 'client']),
                'supplier' => $this->partyName($record, ['supplier', 'vendor']),
                'salesperson' => $this->partyName($record, ['salesperson']),
                'sales_channel' => (string) ($record->salesChannel?->name ?? ''),
                'branch' => (string) ($record->branch?->name ?? ''),
                'warehouse' => (string) ($record->warehouse?->name ?? ''),
                'status' => $this->statusLabel($record),
                'type' => $this->formatEnum($record->type),
                'subtotal', 'discount', 'total' => $this->formatMoney($record->getAttribute($key)),
                'issue_date', 'start_date', 'end_date', 'valid_until' => $this->formatDate($record->getAttribute($key)),
                'created_at', 'updated_at' => $record->getAttribute($key)?->format('d/m/Y H:i') ?? '',
                default => (string) ($record->getAttribute($key) ?? ''),
            };
        }

        return $row;
    }

    /**
     * @param  list<string>  $roles
     */
    private function partyName(CommercialDocument $document, array $roles): string
    {
        $party = $document->parties->first(
            fn ($item) => in_array((string) ($item->role ?? ''), $roles, true),
        );

        return (string) ($party?->partner?->name ?? '');
    }

    private function statusLabel(CommercialDocument $record): string
    {
        $label = $record->getAttribute('status_label');

        if (filled($label)) {
            return (string) $label;
        }

        $status = $record->status instanceof BackedEnum ? $record->status : CommercialDocumentStatus::tryFrom((string) $record->status);

        return $status instanceof CommercialDocumentStatus ? $status->label() : $this->formatEnum($record->status);
    }

    private function formatEnum(mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            return method_exists($value, 'label')
                ? (string) $value->label()
                : (string) $value->value;
        }

        return (string) ($value ?? '');
    }

    private function formatMoney(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return number_format((float) $value, 2, ',', '.');
    }

    private function formatDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d/m/Y');
        }

        return (string) ($value ?? '');
    }
}
