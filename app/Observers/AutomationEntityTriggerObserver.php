<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Automation\AgentTriggerService;
use App\Support\Automation\AutomationFilterScopeRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * Dispara eventos {escopo}.created|updated|deleted para modelos do catálogo de automação.
 */
final class AutomationEntityTriggerObserver
{
    public function __construct(
        private readonly AgentTriggerService $triggers,
    ) {}

    public function created(Model $model): void
    {
        $this->fire($model, 'created');
    }

    public function updated(Model $model): void
    {
        if ($model->wasRecentlyCreated) {
            return;
        }

        $this->fire($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        $this->fire($model, 'deleted');
    }

    private function fire(Model $model, string $action): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if ($model instanceof CommercialDocument || $model instanceof FinancialTitle) {
            return;
        }

        $scope = AutomationFilterScopeRegistry::scopeForModel($model);
        if ($scope === null) {
            return;
        }

        $this->triggers->dispatchEntityEvent("{$scope}.{$action}", $model);
    }
}
