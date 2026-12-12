<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Models\AgentAutomation;
use App\Models\AutomationConnectionAction;
use App\Models\AutomationFilterShortcut;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\TicketDetail;
use App\Services\Automation\Connections\AutomationConnectionHttpClient;
use App\Support\Automation\AutomationFilterScopeRegistry;
use App\Support\Automation\FlowAssertionEvaluator;
use App\Support\Automation\FlowContext;
use Illuminate\Support\Carbon;

final class AgentAutomationFilter
{
    public function __construct(
        private readonly AutomationDocumentTqlMatcher $tqlMatcher,
        private readonly AutomationConnectionHttpClient $httpClient,
    ) {}

    public function passes(
        AgentAutomation $automation,
        ?CommercialDocument $document = null,
        ?FinancialTitle $financialTitle = null,
        ?FlowContext $flowContext = null,
    ): bool {
        $filter = $automation->filter_config;

        if ($filter === null || $filter === []) {
            return true;
        }

        $shortcutId = (string) ($filter['shortcut_id'] ?? '');
        if ($shortcutId !== '') {
            $shortcut = AutomationFilterShortcut::query()->find($shortcutId);
            if ($shortcut !== null) {
                $filter = $shortcut->toFilterConfig();
            }
        }

        $mode = (string) ($filter['mode'] ?? 'preset');

        if ($mode === 'composite' && is_array($filter['parts'] ?? null)) {
            return $this->passesComposite($filter, $document, $financialTitle, $flowContext);
        }

        if ($mode === 'api') {
            return $this->passesApiCondition($filter, $document, $flowContext);
        }

        if ($mode === 'tql' && filled($filter['tql'] ?? null)) {
            return $this->passesScopedTql(
                (string) $filter['scope'],
                (string) $filter['tql'],
                $document,
                $financialTitle,
                $flowContext,
            );
        }

        return $this->passesPresetFlags($filter, $document, $financialTitle);
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function passesPresetFlags(array $filter, ?CommercialDocument $document, ?FinancialTitle $financialTitle): bool
    {
        $results = [];

        if (($filter['missing_data'] ?? false) === true) {
            if ($document !== null) {
                $results[] = $this->hasMissingData($document);
            }
        }

        if (($filter['unassigned_ticket'] ?? false) === true) {
            if ($document !== null) {
                $results[] = $this->isUnassignedTicket($document);
            } else {
                $results[] = true;
            }
        }

        if (($filter['financial_overdue'] ?? false) === true) {
            if ($financialTitle !== null) {
                $results[] = $this->matchesFinancialOverduePreset($financialTitle);
            } else {
                $results[] = $document === null;
            }
        }

        if (($filter['rental_ending_days'] ?? null) !== null) {
            $days = (int) $filter['rental_ending_days'];
            if ($days < 1 || $days > 90) {
                $results[] = false;
            } elseif ($document !== null) {
                $results[] = $this->matchesRentalEndingPreset($document, $days);
            } else {
                $results[] = true;
            }
        }

        if ($results === []) {
            return true;
        }

        $matchAll = ($filter['preset_match'] ?? 'any') === 'all';

        if ($matchAll) {
            return ! in_array(false, $results, true);
        }

        return in_array(true, $results, true);
    }

    private function hasMissingData(CommercialDocument $document): bool
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        if ($type === CommercialDocumentType::Sale) {
            return ! $document->parties()->where('role', 'carrier')->exists();
        }

        if ($type === CommercialDocumentType::Rental) {
            return ! filled($document->warehouse_id);
        }

        return false;
    }

    private function isUnassignedTicket(CommercialDocument $document): bool
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        if ($type !== CommercialDocumentType::Ticket) {
            return false;
        }

        $assigned = TicketDetail::query()
            ->where('commercial_document_id', $document->id)
            ->value('assigned_to');

        return ! filled($assigned);
    }

    private function matchesFinancialOverduePreset(FinancialTitle $title): bool
    {
        $type = $title->type instanceof FinancialTitleType
            ? $title->type->value
            : (string) $title->type;

        if ($type !== FinancialTitleType::Receivable->value) {
            return false;
        }

        if (! in_array((string) $title->status, ['open', 'partial'], true)) {
            return false;
        }

        if ($title->due_date === null) {
            return false;
        }

        $today = Carbon::today();
        $due = Carbon::parse($title->due_date);

        return $due->lte($today->copy()->addDays(3));
    }

    private function matchesRentalEndingPreset(CommercialDocument $document, int $days): bool
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        if ($type !== CommercialDocumentType::Rental) {
            return false;
        }

        if (! filled($document->end_date)) {
            return false;
        }

        $today = Carbon::today();
        $end = Carbon::parse($document->end_date);

        return $end->gte($today) && $end->lte($today->copy()->addDays($days));
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function passesComposite(
        array $filter,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FlowContext $flowContext,
    ): bool {
        $parts = is_array($filter['parts'] ?? null) ? $filter['parts'] : [];
        if ($parts === []) {
            return true;
        }

        $matchAll = ($filter['match'] ?? 'any') === 'all';
        $results = [];

        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }
            $results[] = $this->passesPart($part, $document, $financialTitle, $flowContext);
        }

        if ($matchAll) {
            return $results !== [] && ! in_array(false, $results, true);
        }

        return in_array(true, $results, true);
    }

    /**
     * @param  array<string, mixed>  $part
     */
    private function passesPart(
        array $part,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FlowContext $flowContext,
    ): bool {
        $mode = (string) ($part['mode'] ?? 'preset');

        if ($mode === 'api') {
            return $this->passesApiCondition($part, $document, $flowContext);
        }

        if ($mode === 'tql' && filled($part['tql'] ?? null)) {
            return $this->passesScopedTql(
                (string) ($part['scope'] ?? 'commercial_document'),
                (string) $part['tql'],
                $document,
                $financialTitle,
                $flowContext,
            );
        }

        return $this->passesPresetFlags(
            array_merge(['preset_match' => $part['preset_match'] ?? 'any'], is_array($part['filter'] ?? null) ? $part['filter'] : $part),
            $document,
            $financialTitle,
        );
    }

    private function passesScopedTql(
        string $scope,
        string $tql,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FlowContext $flowContext = null,
    ): bool {
        $scope = AutomationFilterScopeRegistry::isValid($scope) ? $scope : 'commercial_document';
        $subjectId = AutomationFilterScopeRegistry::resolveSubjectId($scope, $document, $financialTitle, $flowContext);

        if ($subjectId === null) {
            return false;
        }

        return $this->tqlMatcher->matchesScopedRecord($scope, $subjectId, $tql);
    }

    /**
     * @param  array<string, mixed>  $condition
     */
    private function passesApiCondition(array $condition, ?CommercialDocument $document, ?FlowContext $flowContext): bool
    {
        $actionId = (string) ($condition['connection_action_id'] ?? '');
        if ($actionId === '') {
            return false;
        }

        $action = AutomationConnectionAction::query()->with(['connection', 'fieldMaps'])->find($actionId);
        if ($action === null) {
            return false;
        }

        $context = $flowContext ?? new FlowContext;
        $result = $this->httpClient->call($action, $document, $context, "condition:{$actionId}");
        $context->mergeApiResult($actionId, $result);

        if (filled($result['error'] ?? null)) {
            return match ($condition['on_error'] ?? 'branch_no') {
                'fail', 'skip_flow' => false,
                default => false,
            };
        }

        $body = is_array($result['body'] ?? null) ? $result['body'] : [];
        $assertions = is_array($condition['assertions'] ?? null) ? $condition['assertions'] : [];

        return FlowAssertionEvaluator::passes($assertions, $body);
    }
}
