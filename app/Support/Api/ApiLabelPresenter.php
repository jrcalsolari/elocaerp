<?php

namespace App\Support\Api;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Status\StatusService;
use BackedEnum;
use UnitEnum;

class ApiLabelPresenter
{
    /** @var array<string, array{labels: array<string, string>, tones: array<string, string>}>|null */
    private ?array $catalogs = null;

    public function __construct(
        private readonly StatusService $statuses,
    ) {}

    public function enumValue(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    public function enumLabel(mixed $value): ?string
    {
        if (is_object($value) && method_exists($value, 'label')) {
            return $value->label();
        }

        return $this->enumValue($value);
    }

    public function statusLabel(EntityType|string $entityType, ?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return $this->catalogs()[$type]['labels'][$key] ?? $key;
    }

    public function statusTone(EntityType|string $entityType, ?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return $this->catalogs()[$type]['tones'][$key] ?? null;
    }

    /**
     * @return array{status: string|null, status_label: string|null, status_tone: string|null}
     */
    public function statusFields(EntityType|string $entityType, ?string $key, ?string $labelOverride = null): array
    {
        return [
            'status' => $key,
            'status_label' => $labelOverride ?? $this->statusLabel($entityType, $key),
            'status_tone' => $this->statusTone($entityType, $key),
        ];
    }

    /**
     * @return array{type: string|null, type_label: string|null}
     */
    public function typeFields(mixed $type): array
    {
        return [
            'type' => $this->enumValue($type),
            'type_label' => $this->enumLabel($type),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forPartner(Partner $partner): array
    {
        return [
            ...$this->typeFields($partner->type),
            ...$this->statusFields(EntityType::Partner, $this->enumValue($partner->status)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forProduct(Product $product): array
    {
        return [
            ...$this->statusFields(EntityType::Product, $this->enumValue($product->status)),
            'control_mode' => $this->enumValue($product->control_mode),
            'control_mode_label' => $this->enumLabel($product->control_mode),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forStockMovement(StockMovement $movement): array
    {
        return [
            ...$this->typeFields($movement->type),
            'track' => $this->enumValue($movement->track),
            'track_label' => $this->enumLabel($movement->track),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forFinancialTitle(FinancialTitle $title): array
    {
        $status = $this->enumValue($title->status);
        $overdue = $title->isOverdue();

        return [
            ...$this->typeFields($title->type),
            ...$this->statusFields(
                EntityType::FinancialTitle,
                $status,
                $overdue ? 'Atrasado' : null,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forCommercialDocument(CommercialDocument $document): array
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        $entityType = $type?->statusEntityType() ?? EntityType::CommercialDocument;

        return [
            ...$this->typeFields($document->type),
            ...$this->statusFields($entityType, $this->enumValue($document->status)),
        ];
    }

    /**
     * @return array<string, array{labels: array<string, string>, tones: array<string, string>}>
     */
    private function catalogs(): array
    {
        if ($this->catalogs !== null) {
            return $this->catalogs;
        }

        $this->catalogs = [];

        foreach ($this->statuses->sharedCatalogs() as $entityType => $catalog) {
            $this->catalogs[$entityType] = [
                'labels' => $catalog['labels'] ?? [],
                'tones' => $catalog['tones'] ?? [],
            ];
        }

        $this->catalogs[EntityType::FinancialTitle->value]['labels']['overdue'] ??= 'Atrasado';
        $this->catalogs[EntityType::FinancialTitle->value]['tones']['overdue'] ??= 'red';

        return $this->catalogs;
    }
}
