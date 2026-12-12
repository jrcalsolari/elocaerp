<?php

namespace App\Reports\Engines;

use App\Enums\PartnerType;
use App\Models\Partner;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportEntityContext;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\CustomField\EntityCustomFieldColumns;
use App\Support\Export\PartnerListExportColumns;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;

class PartnerReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'partner';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        $preset = (string) $definition->option('preset', 'clientes');
        $columns = ReportColumnRegistry::columnsFor($definition);
        if ($columns === []) {
            $columns = $this->columnsForPreset($preset);
        }

        $context = ReportEntityContext::forDefinition($definition);
        $customFields = app(EntityCustomFieldColumns::class);
        $tqlFields = TqlRelationValues::enrichPartnerFields(
            $customFields->tqlFields($context['entity'], PartnerTqlFields::definitions(), $context['scope']),
        );

        $query = Partner::query()
            ->with(array_merge(Partner::listEagerLoads(), ['commercialResponsible:id,name']))
            ->whereNull('merged_into_id');

        $this->applyRoleFilter($query, (string) $definition->option('role', 'client'));

        if ($preset === 'aniversariantes') {
            $month = filled($filters['birth_month'] ?? null)
                ? (int) $filters['birth_month']
                : now()->month;
            $query->whereNotNull('birth_date')->whereMonth('birth_date', $month);
        }

        if (filled($filters['name'] ?? null)) {
            $query->where(function (Builder $q) use ($filters) {
                $q->where('name', 'like', '%'.$filters['name'].'%')
                    ->orWhere('legal_name', 'like', '%'.$filters['name'].'%')
                    ->orWhere('trade_name', 'like', '%'.$filters['name'].'%');
            });
        }

        if (filled($filters['email'] ?? null)) {
            $query->where('email', 'like', '%'.$filters['email'].'%');
        }

        if (filled($filters['phone'] ?? null)) {
            $query->where(function (Builder $q) use ($filters) {
                $q->where('phone', 'like', '%'.$filters['phone'].'%')
                    ->orWhere('whatsapp', 'like', '%'.$filters['phone'].'%');
            });
        }

        if (filled($filters['city'] ?? null)) {
            $query->whereHas('endereco', fn (Builder $q) => $q->where('city', 'like', '%'.$filters['city'].'%'));
        }

        if (filled($filters['state'] ?? null)) {
            $query->whereHas('endereco', fn (Builder $q) => $q->where('state', $filters['state']));
        }

        if (($filters['active'] ?? null) !== null && $filters['active'] !== '') {
            $status = filter_var($filters['active'], FILTER_VALIDATE_BOOLEAN) ? 'active' : 'inactive';
            $query->where('status', $status);
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if (($filters['seller_id'] ?? []) !== []) {
            $query->whereIn('commercial_responsible_id', $filters['seller_id']);
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', $tqlFields);

        $totalRows = (clone $query)->count();

        $this->applyReportQuerySort($query, $definition, $filters, 'name', 'asc');

        $partners = $query
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $catalogKeys = $this->catalogColumnKeys($columns);
        $rows = $partners->map(fn (Partner $partner) => $this->mapPartnerRow($partner, $catalogKeys))->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => $totalRows],
            $filters,
            ['totalRows' => $totalRows],
        );
    }

    /**
     * @param  Builder<Partner>  $query
     */
    private function applyRoleFilter(Builder $query, string $role): void
    {
        match ($role) {
            'client' => $query->where('is_client', true),
            'supplier' => $query->where('is_supplier', true),
            'carrier' => $query->where('is_carrier', true),
            'employee' => $query->where('is_employee', true),
            'lead' => $query->where('is_lead', true),
            'representative' => $query->where('is_representative', true),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array<int, array{key: string, label: string}>  $columns
     * @return array<string, mixed>
     */
    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function mapPartnerRow(Partner $partner, array $keys): array
    {
        $customFields = app(EntityCustomFieldColumns::class);
        $exportRow = PartnerListExportColumns::mapRow($partner, array_values(array_filter(
            $keys,
            fn (string $key) => ! str_starts_with($key, 'cf_'),
        )));

        foreach ($keys as $key) {
            if (str_starts_with($key, 'cf_')) {
                $exportRow[$key] = $customFields->mapCell($partner->custom_fields, $key);
            }
        }

        if ($exportRow !== []) {
            return $exportRow;
        }

        $address = $partner->endereco;

        return [
            'type' => $partner->type instanceof PartnerType ? $partner->type->label() : $partner->type,
            'name' => $partner->name,
            'legal_name' => $partner->legal_name,
            'trade_name' => $partner->trade_name,
            'document' => $partner->document,
            'birth_date' => $this->formatDate($partner->birth_date ?? null),
            'status' => $partner->status === 'active' ? 'Ativo' : 'Inativo',
            'phone' => $partner->phone,
            'whatsapp' => $partner->whatsapp,
            'email' => $partner->email,
            'endereco_city' => $address?->city,
            'endereco_state' => $address?->state,
            'created_at' => $this->formatDateTime($partner->created_at),
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private function columnsForPreset(string $preset): array
    {
        $base = [
            ['key' => 'type', 'label' => 'Tipo', 'default' => true],
            ['key' => 'name', 'label' => 'Nome/Razão', 'default' => true],
            ['key' => 'document', 'label' => 'Documento', 'default' => true],
            ['key' => 'phone', 'label' => 'Telefone', 'default' => true],
            ['key' => 'email', 'label' => 'E-mail', 'default' => true],
            ['key' => 'trade_name', 'label' => 'Nome fantasia'],
            ['key' => 'legal_name', 'label' => 'Razão social'],
            ['key' => 'cpf', 'label' => 'CPF'],
            ['key' => 'cnpj', 'label' => 'CNPJ'],
            ['key' => 'identity_document', 'label' => 'RG'],
            ['key' => 'state_registration', 'label' => 'IE'],
            ['key' => 'municipal_registration', 'label' => 'IM'],
            ['key' => 'birth_date', 'label' => 'Nascimento'],
            ['key' => 'status', 'label' => 'Situação'],
            ['key' => 'whatsapp', 'label' => 'Celular'],
            ['key' => 'zip_code', 'label' => 'CEP'],
            ['key' => 'street', 'label' => 'Endereço'],
            ['key' => 'neighborhood', 'label' => 'Bairro'],
            ['key' => 'complement', 'label' => 'Complemento'],
            ['key' => 'city', 'label' => 'Cidade'],
            ['key' => 'state', 'label' => 'Estado'],
            ['key' => 'seller', 'label' => 'Vendedor'],
            ['key' => 'notes', 'label' => 'Observações'],
            ['key' => 'created_at', 'label' => 'Cadastrado em'],
        ];

        if ($preset === 'aniversariantes') {
            return array_map(function (array $col) {
                if (in_array($col['key'], ['birth_date', 'name', 'cpf', 'phone', 'whatsapp', 'email', 'city', 'state'], true)) {
                    $col['default'] = true;
                } else {
                    unset($col['default']);
                }

                return $col;
            }, $base);
        }

        return $base;
    }
}
