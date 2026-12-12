<?php

namespace App\Jobs\Automation;

use App\Models\AgentAutomation;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Services\Automation\AgentWorkflowRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteAgentWorkflowJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $automationId,
        public string $triggerKind,
        public ?string $commercialDocumentId = null,
        /** @var array<string, mixed> */
        public array $context = [],
        public ?string $financialTitleId = null,
        public ?string $fiscalDocumentId = null,
    ) {}

    public function handle(AgentWorkflowRunner $runner): void
    {
        $automation = AgentAutomation::query()
            ->with('agent')
            ->find($this->automationId);

        if ($automation === null) {
            return;
        }

        $document = $this->commercialDocumentId !== null
            ? CommercialDocument::query()->find($this->commercialDocumentId)
            : null;

        $financialTitle = $this->financialTitleId !== null
            ? FinancialTitle::query()->find($this->financialTitleId)
            : null;

        $fiscalDocument = $this->fiscalDocumentId !== null
            ? FiscalDocument::query()->find($this->fiscalDocumentId)
            : null;

        $runner->dispatch($automation, $this->triggerKind, $document, $this->context ?? [], $financialTitle, $fiscalDocument);
    }
}
