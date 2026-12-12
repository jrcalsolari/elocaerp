<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\AggregatableOperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Construtor\Runtime\FilterApplier;
use App\Models\Partner;
use App\Models\User;
use App\Support\Api\ApiLabelPresenter;
use App\Support\Tql\PartnerTqlFields;
use Illuminate\Database\Eloquent\Builder;

class PartnersListOperation implements AggregatableOperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::query(
            operation: 'partners.list',
            description: 'Lista parceiros clientes cadastrados',
            handler: self::class,
            permission: 'partners.view',
            filters: ['name', 'status', 'partner_origin', 'partner_classification', 'created_at'],
            responseFields: [
                'id' => 'uuid',
                'name' => 'string',
                'email' => 'string',
                'phone' => 'string',
                'status' => 'string',
                'status_label' => 'string',
                'type' => 'string',
                'type_label' => 'string',
            ],
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $query = $this->baseQuery($filters);

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (Partner $partner) => [
                'id' => $partner->id,
                'name' => $partner->name,
                'email' => $partner->email,
                'phone' => $partner->phone,
                ...app(ApiLabelPresenter::class)->forPartner($partner),
            ])->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function aggregate(User $user, array $filters = [], array $params = [], string $type = 'count', ?string $field = null): float|int
    {
        return $this->baseQuery($filters)->count();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        $query = Partner::query()
            ->where('is_client', true)
            ->orderBy('name');

        FilterApplier::apply($query, $filters, PartnerTqlFields::definitions());

        return $query;
    }
}
