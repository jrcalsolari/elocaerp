<?php

namespace App\Ai\Support;

use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Models\User;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Support\Authorization\FinancialTitlePermissions;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Tools\Request;

class FinancialTitleAgentQuery
{
    public function __construct(
        private readonly FinancialTitleStatusService $titleStatus,
        private readonly FinancialTitleSummaryService $summary,
    ) {}

    public function baseForContext(AiAssistantContext $context): Builder
    {
        $query = FinancialTitle::query()->with([
            'partner:id,name,document',
        ]);

        $direction = $context->financialTitleDirection();

        if ($direction === 'receivable') {
            $query->where('type', FinancialTitleType::Receivable);
        } elseif ($direction === 'payable') {
            $query->where('type', FinancialTitleType::Payable);
        }

        $user = auth()->user();

        if ($user instanceof User) {
            $allowedTypes = FinancialTitlePermissions::allowedTypes($user);

            if (count($allowedTypes) < count(FinancialTitleType::cases())) {
                $query->whereIn('type', array_map(fn (FinancialTitleType $type) => $type->value, $allowedTypes));
            }
        }

        $this->titleStatus->applyListingFilter($query);

        return $query;
    }

    public function constrainOverdueOpen(Builder $query): void
    {
        $query->whereDate('due_date', '<', now()->toDateString())
            ->whereIn('status', $this->titleStatus->openForSettlementKeys());
    }

    /**
     * Recorte comum de listagem e de totais. card tem prioridade sobre open_only e overdue_only.
     *
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $term = addcslashes($search, '%_\\');
            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('description', 'like', '%'.$term.'%')
                    ->orWhereHas('partner', fn (Builder $partner) => $this->wherePartnerName($partner, $term));
            });
        }

        $partner = trim((string) ($filters['partner'] ?? ''));

        if ($partner !== '') {
            $term = addcslashes($partner, '%_\\');
            $query->whereHas('partner', fn (Builder $partnerQuery) => $this->wherePartnerName($partnerQuery, $term));
        }

        $status = trim((string) ($filters['status'] ?? ''));

        if ($status !== '') {
            $query->where('status', $status);
        }

        $card = trim((string) ($filters['card'] ?? ''));

        if ($card !== '') {
            $this->summary->applyCardFilter($query, $card);
        } elseif (! empty($filters['open_only'])) {
            $this->summary->applyCardFilter($query, 'open');
        } elseif (! empty($filters['overdue_only'])) {
            $this->constrainOverdueOpen($query);
        }

        $period = trim((string) ($filters['period'] ?? ''));

        if ($period !== '') {
            $this->summary->applyPeriodFilter(
                $query,
                $period,
                isset($filters['period_start']) ? (string) $filters['period_start'] : null,
                isset($filters['period_end']) ? (string) $filters['period_end'] : null,
            );
        }

        $dueFrom = trim((string) ($filters['due_from'] ?? ''));
        $dueTo = trim((string) ($filters['due_to'] ?? ''));

        if ($dueFrom !== '') {
            $query->whereDate('due_date', '>=', $dueFrom);
        }

        if ($dueTo !== '') {
            $query->whereDate('due_date', '<=', $dueTo);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function filtersFromToolRequest(Request $request): array
    {
        $filters = [];

        foreach (['search', 'partner', 'status', 'card', 'period', 'period_start', 'period_end', 'due_from', 'due_to'] as $key) {
            if ($request->has($key) && trim((string) $request->string($key)) !== '') {
                $filters[$key] = trim((string) $request->string($key));
            }
        }

        if ($request->boolean('open_only')) {
            $filters['open_only'] = true;
        }

        if ($request->boolean('overdue_only')) {
            $filters['overdue_only'] = true;
        }

        return $filters;
    }

    private function wherePartnerName(Builder $partner, string $term): void
    {
        $like = '%'.$term.'%';

        $partner->where(function (Builder $names) use ($like): void {
            $names->where('name', 'like', $like)
                ->orWhere('trade_name', 'like', $like)
                ->orWhere('legal_name', 'like', $like);
        });
    }
}
