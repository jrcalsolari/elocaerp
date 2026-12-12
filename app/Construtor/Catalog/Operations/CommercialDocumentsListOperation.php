<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\AggregatableOperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Construtor\Runtime\FilterApplier;
use App\Models\CommercialDocument;
use App\Models\User;
use App\Support\Api\ApiLabelPresenter;
use App\Support\Tql\CommercialDocumentTqlFields;
use Illuminate\Database\Eloquent\Builder;

class CommercialDocumentsListOperation implements AggregatableOperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::query(
            operation: 'commercial_documents.list',
            description: 'Lista contratos, locações e orçamentos comerciais',
            handler: self::class,
            permission: 'partners.view',
            filters: ['number', 'status', 'type', 'branch', 'start_date', 'end_date', 'total', 'issue_date'],
            responseFields: [
                'id' => 'uuid',
                'number' => 'string',
                'customer.name' => 'string',
                'end_date' => 'date',
                'total' => 'decimal',
                'status' => 'string',
                'status_label' => 'string',
                'type' => 'string',
                'type_label' => 'string',
            ],
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $query = $this->baseQuery($filters, $params);

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(function (CommercialDocument $document) {
                $customer = $document->parties->first()?->partner;

                return [
                    'id' => $document->id,
                    'number' => $document->number,
                    'customer' => [
                        'id' => $customer?->id,
                        'name' => $customer?->name,
                    ],
                    'end_date' => $document->end_date?->format('Y-m-d'),
                    'total' => $document->total,
                    ...app(ApiLabelPresenter::class)->forCommercialDocument($document),
                ];
            })->all(),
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
        $query = $this->baseQuery($filters, $params);

        if ($type === 'sum') {
            $column = in_array($field, ['total', 'subtotal'], true) ? $field : 'total';

            return (float) $query->sum($column);
        }

        return $query->count();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $params
     */
    private function baseQuery(array $filters, array $params): Builder
    {
        $query = CommercialDocument::query()
            ->with(['parties.partner'])
            ->orderByDesc('created_at');

        FilterApplier::apply($query, $filters, CommercialDocumentTqlFields::definitions());

        $sortField = (string) ($params['sort'] ?? $params['sort_field'] ?? '');
        $sortDirection = strtolower((string) ($params['direction'] ?? $params['sort_direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSorts = ['total', 'end_date', 'number', 'created_at', 'issue_date'];

        if ($sortField !== '' && in_array($sortField, $allowedSorts, true)) {
            $query->orderBy($sortField, $sortDirection);
        }

        return $query;
    }
}
