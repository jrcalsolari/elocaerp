<?php

namespace App\Support\Http;

use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Fiscal\BillingCycleBillability;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AppliesBillingCycleListFilters
{
    /**
     * @param  array<string, array{column: string, kind: string, values?: array, hasSlug?: bool, relation?: string}>  $fields
     * @return array{search: string, tql: string, summary_card: ?string, month: ?string}
     */
    public static function apply(
        Builder $query,
        Request $request,
        array $fields,
        SimpleFieldQlService $tql,
    ): array {
        $search = trim((string) $request->input('search', ''));
        $tqlQuery = trim((string) $request->input('tql', ''));
        $summaryCard = $request->input('summary_card');
        $month = $request->input('month');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $q) use ($like, $search) {
                $q->where('billing_cycles.cycle_number', 'like', $like)
                    ->orWhereHas('document', fn (Builder $doc) => $doc->where('number', 'like', $like))
                    ->orWhereHas('document.parties', function (Builder $party) use ($like) {
                        $party->whereIn('role', ['customer', 'client'])
                            ->whereHas('partner', fn (Builder $partner) => $partner->where('name', 'like', $like));
                    });

                if (is_numeric($search)) {
                    $q->orWhere('billing_cycles.cycle_number', (int) $search);
                }
            });
        }

        [$cleanTql, $customFields] = self::extractCustomFields($tqlQuery);
        $compilerFields = self::compilerFieldsWithoutCustom($fields);

        $tql->applySafely($query, $cleanTql, $compilerFields);

        self::applyCustomFieldFilters($query, $customFields, $fields);
        self::applySummaryCard($query, is_string($summaryCard) ? $summaryCard : null, is_string($month) ? $month : null);

        return [
            'search' => $search,
            'tql' => $tqlQuery,
            'summary_card' => is_string($summaryCard) ? $summaryCard : null,
            'month' => is_string($month) ? $month : null,
        ];
    }

    /**
     * Valida o TQL da listagem de faturamento: os campos calculados (customer, billable, has_title, generate_date)
     * saem antes, o restante passa pelo compilador. Devolve a mensagem de erro ou null.
     *
     * @param  array<string, array{column: string, kind: string, values?: array, hasSlug?: bool, relation?: string}>  $fields
     */
    public static function validateTql(Builder $query, string $tqlQuery, array $fields, SimpleFieldQlService $tql): ?string
    {
        [$cleanTql] = self::extractCustomFields(trim($tqlQuery));

        return $cleanTql === '' ? null : $tql->validate($query, $cleanTql, self::compilerFieldsWithoutCustom($fields));
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array, hasSlug?: bool, relation?: string}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array, hasSlug?: bool, relation?: string}>
     */
    private static function compilerFieldsWithoutCustom(array $fields): array
    {
        $compiler = SimpleFieldQlSchema::compilerFields($fields);

        unset($compiler['customer'], $compiler['billable'], $compiler['has_title'], $compiler['generate_date']);

        return $compiler;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function extractCustomFields(string $tqlQuery): array
    {
        if ($tqlQuery === '') {
            return ['', []];
        }

        $custom = [];
        $clean = $tqlQuery;

        if (preg_match('/generate_date\s+BETWEEN\s+\("([^"]+)",\s*"([^"]+)"\)/iu', $clean, $between)) {
            $custom['generate_date_between'] = $between;
            $clean = trim(preg_replace('/generate_date\s+BETWEEN\s+\("([^"]+)",\s*"([^"]+)"\)/iu', '', $clean) ?? $clean);
        }

        $patterns = [
            'customer' => '/customer\s*(=|!=)\s*"([^"]+)"/iu',
            'billable' => '/billable\s*(=|!=)\s*(true|false|sim|n[aã]o|yes|no|1|0)/iu',
            'has_title' => '/has_title\s*(=|!=)\s*(true|false|sim|n[aã]o|yes|no|1|0)/iu',
            'generate_date' => '/generate_date\s*(=|!=|>=|<=|>|<)\s*"([^"]+)"/iu',
        ];

        foreach ($patterns as $field => $pattern) {
            if (preg_match($pattern, $clean, $matches)) {
                $custom[$field] = $matches;
                $clean = trim(preg_replace($pattern, '', $clean) ?? $clean);
            }
        }

        $clean = trim(preg_replace('/\s*(AND|OR)\s*(AND|OR)\s*/iu', ' AND ', $clean) ?? $clean);
        $clean = trim(preg_replace('/^\s*(AND|OR)\s*/iu', '', $clean) ?? $clean);
        $clean = trim(preg_replace('/\s*(AND|OR)\s*$/iu', '', $clean) ?? $clean);

        return [$clean, $custom];
    }

    /**
     * @param  array<string, mixed>  $customFields
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     */
    private static function applyCustomFieldFilters(Builder $query, array $customFields, array $fields): void
    {
        if (isset($customFields['customer'])) {
            [, $op, $value] = $customFields['customer'];
            $partnerId = self::resolvePartnerId((string) $value, $fields['customer']['values'] ?? []);
            $matcher = fn (Builder $sub) => $sub->whereIn('role', ['customer', 'client'])
                ->where('partner_id', $partnerId);

            if ($op === '!=') {
                $query->whereDoesntHave('document.parties', $matcher);
            } else {
                $query->whereHas('document.parties', $matcher);
            }
        }

        if (isset($customFields['billable'])) {
            [, , $raw] = $customFields['billable'];
            $wantBillable = self::parseBool((string) $raw);
            self::applyBillableScope($query, $wantBillable);
        }

        if (isset($customFields['has_title'])) {
            [, , $raw] = $customFields['has_title'];
            $wantTitle = self::parseBool((string) $raw);

            if ($wantTitle) {
                $query->whereHas('financialTitle');
            } else {
                $query->whereDoesntHave('financialTitle');
            }
        }

        if (isset($customFields['generate_date'])) {
            [, $op, $dateRaw] = $customFields['generate_date'];
            $date = Carbon::parse($dateRaw)->toDateString();
            self::applyGenerateDateFilter($query, $op, $date);
        }

        if (isset($customFields['generate_date_between'])) {
            [, $start, $end] = $customFields['generate_date_between'];
            self::applyGenerateDateBetween($query, $start, $end);
        }
    }

    public static function applySummaryCard(Builder $query, ?string $card, ?string $month): void
    {
        if ($card === null || $card === '') {
            return;
        }

        $today = now()->toDateString();
        $monthKey = $month ?? now()->format('Y-m');
        $start = Carbon::parse($monthKey.'-01')->startOfMonth()->toDateString();
        $end = Carbon::parse($monthKey.'-01')->endOfMonth()->toDateString();

        match ($card) {
            'pending' => $query
                ->where('billing_cycles.status', 'pending')
                ->tap(fn (Builder $q) => self::applyBillableScope($q, true)),
            'generate_today' => $query
                ->where('billing_cycles.status', 'pending')
                ->tap(fn (Builder $q) => self::applyBillableScope($q, true))
                ->tap(fn (Builder $q) => self::applyGenerateDateFilter($q, '=', $today)),
            'generate_month' => $query
                ->where('billing_cycles.status', 'pending')
                ->tap(fn (Builder $q) => self::applyBillableScope($q, true))
                ->tap(fn (Builder $q) => self::applyGenerateDateBetween($q, $start, $end)),
            'due_month' => $query
                ->where('billing_cycles.status', 'pending')
                ->whereBetween('billing_cycles.due_date', [$start, $end])
                ->tap(fn (Builder $q) => self::applyBillableScope($q, true)),
            'invoiced' => $query->where('billing_cycles.status', 'invoiced'),
            'blocked' => $query
                ->where('billing_cycles.status', 'pending')
                ->where(function (Builder $q) {
                    $q->whereHas('document', function (Builder $doc) {
                        $doc->whereIn('status', BillingCycleBillability::blockingDocumentStatuses());
                    })->orWhereDoesntHave('document');
                }),
            default => null,
        };
    }

    private static function applyBillableScope(Builder $query, bool $billable): void
    {
        if ($billable) {
            BillingCycleBillability::scopePendingBillable($query);

            return;
        }

        $query->where(function (Builder $q) {
            $q->where('billing_cycles.status', 'cancelled')
                ->orWhere('billing_cycles.status', 'invoiced')
                ->orWhereHas('document', function (Builder $doc) {
                    $doc->whereIn('status', BillingCycleBillability::blockingDocumentStatuses());
                })
                ->orWhereDoesntHave('document');
        });
    }

    private static function applyGenerateDateFilter(Builder $query, string $op, string $date): Builder
    {
        $expression = self::generateDateSqlExpression();

        return match ($op) {
            '=', '==' => $query->whereRaw("{$expression} = ?", [$date]),
            '!=' => $query->whereRaw("{$expression} != ?", [$date]),
            '>' => $query->whereRaw("{$expression} > ?", [$date]),
            '<' => $query->whereRaw("{$expression} < ?", [$date]),
            '>=' => $query->whereRaw("{$expression} >= ?", [$date]),
            '<=' => $query->whereRaw("{$expression} <= ?", [$date]),
            default => $query->whereRaw("{$expression} = ?", [$date]),
        };
    }

    private static function applyGenerateDateBetween(Builder $query, string $start, string $end): Builder
    {
        $expression = self::generateDateSqlExpression();

        return $query->whereRaw("{$expression} BETWEEN ? AND ?", [$start, $end]);
    }

    private static function generateDateSqlExpression(): string
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            return "(billing_cycles.due_date - (COALESCE((commercial_documents.metadata->>'invoice_generate_days_before')::int, 0) * INTERVAL '1 day'))::date";
        }

        if ($driver === 'sqlite') {
            return "date(billing_cycles.due_date, '-' || COALESCE(CAST(json_extract(commercial_documents.metadata, '$.invoice_generate_days_before') AS INTEGER), 0) || ' days')";
        }

        return 'DATE_SUB(billing_cycles.due_date, INTERVAL COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(commercial_documents.metadata, "$.invoice_generate_days_before")) AS UNSIGNED), 0) DAY)';
    }

    /**
     * @param  array<int, array{id: string, name: string}>  $options
     */
    private static function resolvePartnerId(string $value, array $options): string
    {
        foreach ($options as $option) {
            if ((string) $option['id'] === $value) {
                return (string) $option['id'];
            }
            if (isset($option['name']) && mb_strtolower((string) $option['name']) === mb_strtolower($value)) {
                return (string) $option['id'];
            }
        }

        return $value;
    }

    private static function parseBool(string $raw): bool
    {
        return in_array(mb_strtolower($raw), ['true', '1', 'yes', 'sim'], true);
    }
}
