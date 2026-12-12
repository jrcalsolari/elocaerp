<?php

namespace App\Support\Export;

use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Models\Partner;
use App\Services\CustomField\CustomFieldService;
use App\Services\Partner\PartnerService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\CustomField\EntityCustomFieldColumns;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class PartnerCatalogExportHandler implements CatalogListExportHandler
{
    public function __construct(
        private readonly PartnerRoleKind $role,
        private readonly SimpleFieldQlService $tql,
    ) {}

    public function key(): string
    {
        return 'partners.'.$this->role->value;
    }

    public function title(): string
    {
        return $this->role->label();
    }

    public function filenamePrefix(): string
    {
        return $this->role->value;
    }

    public function permission(): ?string
    {
        return 'partners.view';
    }

    public function availableColumns(): array
    {
        $columns = PartnerListExportColumns::definitions();
        $scope = FormRequiredScope::forPartnerRole($this->role);

        return app(EntityCustomFieldColumns::class)
            ->appendColumnDefinitions($columns, 'partner', $scope);
    }

    public function buildQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = app(PartnerService::class)
            ->queryForRole($this->role)
            ->with(array_merge(Partner::listEagerLoads(), []))
            ->orderBy('name');

        if (! $applyListFilters) {
            return $query;
        }

        $scope = FormRequiredScope::forPartnerRole($this->role);
        $fields = TqlRelationValues::enrichPartnerFields(
            app(CustomFieldService::class)->injectTqlFields(
                'partner',
                PartnerTqlFields::definitions(),
                $scope,
            ),
        );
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
        $row = PartnerListExportColumns::mapRow($record, array_values(array_filter(
            $selectedColumnKeys,
            fn (string $key) => ! str_starts_with($key, 'cf_'),
        )));

        $customFields = app(EntityCustomFieldColumns::class);
        foreach ($selectedColumnKeys as $key) {
            if (str_starts_with($key, 'cf_')) {
                $row[$key] = $customFields->mapCell($record->custom_fields, $key);
            }
        }

        return $row;
    }
}
