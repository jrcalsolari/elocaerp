<?php

namespace App\Observers;

use App\Models\CommercialDocument;
use App\Services\Automation\AgentTriggerService;

class AutomationCommercialDocumentObserver
{
    public function __construct(
        private readonly AgentTriggerService $triggers,
    ) {}

    public function created(CommercialDocument $document): void
    {
        $this->triggers->commercialDocumentSaved($document, true);
    }

    public function updated(CommercialDocument $document): void
    {
        if ($document->wasRecentlyCreated) {
            return;
        }

        $this->triggers->commercialDocumentSaved($document, false);
    }

    public function deleted(CommercialDocument $document): void
    {
        $this->triggers->commercialDocumentDeleted($document);
    }
}
