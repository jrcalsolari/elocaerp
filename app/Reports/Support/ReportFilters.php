<?php

namespace App\Reports\Support;

use App\Reports\ReportCatalog;
use App\Reports\ReportDefinition;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportFilters
{
    public const EXPORT_PER_PAGE = 10_000;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function forExport(array $filters): array
    {
        $filters['per_page'] = self::EXPORT_PER_PAGE;

        return $filters;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromRequest(Request $request): array
    {
        $columns = $request->input('columns', $request->query('columns'));
        if (is_string($columns)) {
            $columns = array_filter(array_map('trim', explode(',', $columns)));
        }
        if (! is_array($columns)) {
            $columns = $request->query('columns', []);
            if (! is_array($columns)) {
                $columns = [];
            }
        }

        return [
            'branch_id' => $request->input('branch_id'),
            'branch_ids' => self::arrayOrSingle($request->input('branch_ids') ?? $request->input('loja')),
            'date_from' => self::parseDate($request->input('date_from') ?? $request->input('data_inicio')),
            'date_to' => self::parseDate($request->input('date_to') ?? $request->input('data_fim')),
            'delivery_from' => self::parseDate($request->input('delivery_from') ?? $request->input('data_inicio_e')),
            'delivery_to' => self::parseDate($request->input('delivery_to') ?? $request->input('data_fim_e')),
            'competence_from' => self::parseDate($request->input('competence_from')),
            'competence_to' => self::parseDate($request->input('competence_to')),
            'status' => self::arrayOrSingle($request->input('status') ?? $request->input('situacao')),
            'partner_id' => $request->input('partner_id') ?? $request->input('cliente-id'),
            'product_id' => $request->input('product_id') ?? $request->input('produto'),
            'service_id' => $request->input('service_id') ?? $request->input('servico'),
            'seller_id' => self::arrayOrSingle($request->input('seller_id') ?? $request->input('vendedor')),
            'technician_id' => self::arrayOrSingle($request->input('technician_id') ?? $request->input('tecnico-id')),
            'supplier_id' => $request->input('supplier_id') ?? $request->input('fornecedor'),
            'category_id' => $request->input('category_id') ?? $request->input('grupo'),
            'sales_channel_id' => self::arrayOrSingle($request->input('sales_channel_id') ?? $request->input('canal-venda')),
            'cost_center_id' => self::arrayOrSingle($request->input('cost_center_id') ?? $request->input('centro-custo')),
            'payment_method_id' => self::arrayOrSingle($request->input('payment_method_id') ?? $request->input('forma_pagamento')),
            'financial_account_id' => self::arrayOrSingle($request->input('financial_account_id') ?? $request->input('conta_bancaria')),
            'chart_of_account_id' => self::arrayOrSingle($request->input('chart_of_account_id') ?? $request->input('categoria')),
            'document_type' => self::arrayOrSingle($request->input('document_type') ?? $request->input('tipo')),
            'fiscal_type' => $request->input('fiscal_type'),
            'abc_class' => $request->input('abc_class') ?? $request->input('classe_abc'),
            'name' => $request->input('name') ?? $request->input('nome'),
            'code' => $request->input('code') ?? $request->input('codigo'),
            'email' => $request->input('email'),
            'phone' => $request->input('phone') ?? $request->input('telefone'),
            'city' => $request->input('city') ?? $request->input('cidade'),
            'state' => $request->input('state') ?? $request->input('estado'),
            'active' => $request->input('active') ?? $request->input('ativo'),
            'birth_month' => $request->input('birth_month') ?? $request->input('meses'),
            'detailed' => filter_var($request->input('detailed', $request->input('detalhado', false)), FILTER_VALIDATE_BOOLEAN),
            'include_returns' => filter_var($request->input('include_returns', $request->input('exibir_devolucoes', false)), FILTER_VALIDATE_BOOLEAN),
            'include_transfers' => filter_var($request->input('include_transfers', $request->input('exibir_transferencia', false)), FILTER_VALIDATE_BOOLEAN),
            'show_previous_balance' => filter_var($request->input('show_previous_balance', $request->input('saldo_anterior', false)), FILTER_VALIDATE_BOOLEAN),
            'movement' => $request->input('movement') ?? $request->input('movimentacao'),
            'entity_type' => $request->input('entity_type') ?? $request->input('tipo-entidade'),
            'description' => $request->input('description') ?? $request->input('nome'),
            'amount_min' => $request->input('amount_min') ?? $request->input('valor_inicio'),
            'amount_max' => $request->input('amount_max') ?? $request->input('valor_fim'),
            'equipment' => $request->input('equipment') ?? $request->input('equipamento'),
            'brand' => $request->input('brand') ?? $request->input('marca'),
            'model' => $request->input('model') ?? $request->input('modelo'),
            'serial' => $request->input('serial') ?? $request->input('serie'),
            'tql' => trim((string) $request->input('tql', '')),
            'view' => $request->input('view', 'lines'),
            'columns' => is_array($columns) ? $columns : [],
            'sort' => filled($request->input('sort')) ? (string) $request->input('sort') : null,
            'direction' => strtolower((string) $request->input('direction', 'asc')) === 'desc' ? 'desc' : 'asc',
            'per_page' => min(500, max(1, (int) $request->input('per_page', 200))),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function arrayOrSingle(mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        if (is_array($value)) {
            return array_values(array_filter($value, fn ($v) => filled($v)));
        }

        return [(string) $value];
    }

    public static function parseDate(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        $value = (string) $value;

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value)) {
            [$d, $m, $y] = explode('/', $value);

            return sprintf('%s-%s-%s', $y, $m, $d);
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function defaultPeriod(array &$filters): void
    {
        if (empty($filters['date_from']) && empty($filters['date_to'])) {
            $filters['date_from'] = now()->startOfMonth()->toDateString();
            $filters['date_to'] = now()->endOfMonth()->toDateString();
        }
    }

    /**
     * Filtros padrão por relatório (mês atual / aniversariantes do mês).
     *
     * @param  array<string, mixed>  $filters
     */
    public static function applyDefaults(ReportDefinition $definition, array &$filters): void
    {
        $kind = ReportCatalog::filterKind($definition);

        if ($kind === 'birth_month') {
            if (! filled($filters['birth_month'] ?? null)) {
                $filters['birth_month'] = (string) now()->month;
            } else {
                $filters['birth_month'] = (string) max(1, min(12, (int) $filters['birth_month']));
            }

            return;
        }

        if ($kind === 'period') {
            self::defaultPeriod($filters);
        }
    }
}
