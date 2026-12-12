<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\FinancialTitle;
use App\Services\Automation\AgentTriggerService;

final class AutomationFinancialTitleObserver
{
    public function __construct(
        private readonly AgentTriggerService $triggers,
    ) {}

    public function created(FinancialTitle $title): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $this->triggers->dispatchEntityEvent('financial_title.created', $title);
    }

    public function updated(FinancialTitle $title): void
    {
        if (! tenancy()->initialized || $title->wasRecentlyCreated) {
            return;
        }

        $this->triggers->dispatchEntityEvent('financial_title.updated', $title);
    }

    public function deleted(FinancialTitle $title): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $this->triggers->dispatchEntityEvent('financial_title.deleted', $title);
    }
}
