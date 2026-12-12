<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\OperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Construtor\Runtime\FilterApplier;
use App\Models\FinancialTitle;
use App\Models\User;
use App\Support\Api\ApiLabelPresenter;
use App\Support\Tql\FinancialTitleTqlFields;

class FinancialTitlesListOperation implements OperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::query(
            operation: 'financial_titles.list',
            description: 'Lista títulos financeiros a receber ou a pagar',
            handler: self::class,
            permission: 'partners.view',
            filters: ['description', 'status', 'type', 'partner', 'amount', 'due_date', 'issue_date'],
            responseFields: [
                'id' => 'uuid',
                'description' => 'string',
                'partner.name' => 'string',
                'amount' => 'decimal',
                'due_date' => 'date',
                'status' => 'string',
                'status_label' => 'string',
                'type' => 'string',
                'type_label' => 'string',
            ],
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $query = FinancialTitle::query()
            ->with('partner:id,name')
            ->orderByDesc('due_date');

        FilterApplier::apply($query, $filters, FinancialTitleTqlFields::definitions());

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (FinancialTitle $title) => [
                'id' => $title->id,
                'description' => $title->description,
                'partner' => [
                    'id' => $title->partner?->id,
                    'name' => $title->partner?->name,
                ],
                'amount' => $title->amount,
                'due_date' => $title->due_date?->format('Y-m-d'),
                ...app(ApiLabelPresenter::class)->forFinancialTitle($title),
            ])->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
