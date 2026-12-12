<?php

namespace App\Support\Export;

use App\Models\Partner;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Tql\PartnerTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class AllPartnersCatalogExportHandler implements CatalogListExportHandler
{
    public function __construct(
        private readonly SimpleFieldQlService $tql,
    ) {}

    public function key(): string
    {
        return 'partners';
    }

    public function title(): string
    {
        return 'Parceiros';
    }

    public function filenamePrefix(): string
    {
        return 'parceiros';
    }

    public function permission(): ?string
    {
        return 'partners.view';
    }

    public function availableColumns(): array
    {
        return PartnerListExportColumns::definitions();
    }

    public function buildQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = Partner::query()
            ->whereNull('merged_into_id')
            ->with(['endereco', 'contato', 'contaCorrente'])
            ->orderBy('name');

        if (! $applyListFilters) {
            return $query;
        }

        $fields = PartnerTqlFields::definitions();
        AppliesEntityListFilters::apply(
            $query,
            $request,
            $fields,
            $this->tql,
            ['name', 'email', 'document', 'phone', 'whatsapp'],
            ['document_digits', 'phone_digits', 'whatsapp_digits'],
        );

        return $query;
    }

    public function mapRow(object $record, array $selectedColumnKeys): array
    {
        /** @var Partner $record */
        return PartnerListExportColumns::mapRow($record, $selectedColumnKeys);
    }
}
