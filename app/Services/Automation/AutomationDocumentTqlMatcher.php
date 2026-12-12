<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Automation\AutomationFilterScopeRegistry;
use Illuminate\Database\Eloquent\Model;

final class AutomationDocumentTqlMatcher
{
    public function __construct(
        private readonly SimpleFieldQlService $tql,
    ) {}

    public function matchesCommercialDocument(CommercialDocument $document, string $tql): bool
    {
        return $this->matchesScopedRecord('commercial_document', (string) $document->id, $tql);
    }

    public function matchesFinancialTitle(FinancialTitle $title, string $tql): bool
    {
        return $this->matchesScopedRecord('financial_title', (string) $title->id, $tql);
    }

    public function matchesScopedRecord(string $scope, string $recordId, string $tql): bool
    {
        $tql = trim($tql);
        if ($tql === '') {
            return true;
        }

        if (! AutomationFilterScopeRegistry::isValid($scope)) {
            return false;
        }

        $modelClass = AutomationFilterScopeRegistry::modelClass($scope);
        if ($modelClass === null) {
            return false;
        }

        /** @var Model $modelClass */
        $fields = AutomationFilterScopeRegistry::fieldDefinitions($scope);
        $query = $modelClass::query()->whereKey($recordId);

        return $this->tql->applySafely($query, $tql, $fields)->exists();
    }
}
