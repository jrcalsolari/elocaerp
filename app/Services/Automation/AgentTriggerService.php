<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\CommercialDocumentType;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\AgentAutomation;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Support\Activation\ActivationExecution;
use App\Support\Automation\AutomationFilterScopeRegistry;
use App\Support\Automation\AutomationTriggerEventCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

final class AgentTriggerService
{
    public function commercialDocumentSaved(CommercialDocument $document, bool $wasRecentlyCreated): void
    {
        if (ActivationExecution::isActive()) {
            return;
        }

        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        if ($type === null) {
            return;
        }

        $action = $wasRecentlyCreated ? 'created' : 'updated';
        $scope = $this->commercialScopeForType($type);
        $this->dispatchEntityEvent("{$scope}.{$action}", $document);

        foreach ($this->legacyCommercialEvents($type, $action) as $legacyKey) {
            $this->dispatchEvent($legacyKey, $document, $scope, subject: $document);
        }
    }

    public function commercialDocumentDeleted(CommercialDocument $document): void
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        if ($type === null) {
            return;
        }

        $scope = $this->commercialScopeForType($type);
        $this->dispatchEntityEvent("{$scope}.deleted", $document);

        foreach ($this->legacyCommercialEvents($type, 'deleted') as $legacyKey) {
            $this->dispatchEvent($legacyKey, $document, $scope, subject: $document);
        }
    }

    public function dispatchDomainEvent(string $eventKey, ?CommercialDocument $document = null): void
    {
        $scope = AutomationTriggerEventCatalog::scopeFromEvent($eventKey) ?? 'commercial_document';
        $this->dispatchEvent($eventKey, $document, $scope, subject: $document);
    }

    public function dispatchEntityEvent(string $eventKey, Model $subject): void
    {
        if (ActivationExecution::isActive()) {
            return;
        }

        $scope = AutomationTriggerEventCatalog::scopeFromEvent($eventKey)
            ?? AutomationFilterScopeRegistry::scopeForModel($subject)
            ?? 'commercial_document';

        $document = $subject instanceof CommercialDocument ? $subject : null;
        $financialTitle = $subject instanceof FinancialTitle ? $subject : null;
        $fiscalDocument = $subject instanceof FiscalDocument ? $subject : null;

        $this->dispatchEvent($eventKey, $document, $scope, $financialTitle, $subject, $fiscalDocument);
    }

    /**
     * Webhook de entrada processado (ou com falha): dispara fluxos que escutam qualquer webhook ou este em especial,
     * com o payload recebido e os registros gravados no contexto do fluxo.
     *
     * @param  'processed'|'failed'  $outcome
     * @param  array<string, mixed>  $inboundContext
     */
    public function inboundWebhookOutcome(string $webhookId, string $outcome, ?Model $subject, array $inboundContext): void
    {
        if (! tenancy()->initialized || ActivationExecution::isActive()) {
            return;
        }

        $eventKeys = ["inbound_webhook.{$outcome}", "inbound_webhook.{$webhookId}.{$outcome}"];
        $scope = $subject !== null ? AutomationFilterScopeRegistry::scopeForModel($subject) : null;

        $automations = $this->automationsForEvent($eventKeys[0])
            ->merge($this->automationsForEvent($eventKeys[1]))
            ->unique('id');

        foreach ($automations as $automation) {
            ExecuteAgentWorkflowJob::dispatch(
                (string) $automation->id,
                'event',
                $subject instanceof CommercialDocument ? (string) $subject->id : null,
                context: [
                    'flow_context' => [
                        'trigger_subject' => [
                            'scope' => $scope ?? 'inbound_webhook',
                            'id' => $subject !== null ? (string) $subject->getKey() : null,
                        ],
                        'inbound_webhook' => $inboundContext,
                    ],
                ],
                financialTitleId: $subject instanceof FinancialTitle ? (string) $subject->id : null,
            );
        }
    }

    private function dispatchEvent(
        string $eventKey,
        ?CommercialDocument $document,
        string $subjectScope,
        ?FinancialTitle $financialTitle = null,
        ?Model $subject = null,
        ?FiscalDocument $fiscalDocument = null,
    ): void {
        if (! tenancy()->initialized) {
            return;
        }

        if (ActivationExecution::isActive()) {
            return;
        }

        $automations = $this->automationsForEvent($eventKey);

        foreach ($automations as $automation) {
            $subjectId = $subject !== null ? (string) $subject->getKey() : null;

            ExecuteAgentWorkflowJob::dispatch(
                (string) $automation->id,
                'event',
                $document !== null ? (string) $document->id : null,
                context: [
                    'flow_context' => [
                        'trigger_subject' => [
                            'scope' => $subjectScope,
                            'id' => $subjectId,
                        ],
                    ],
                ],
                financialTitleId: $financialTitle !== null ? (string) $financialTitle->id : null,
                fiscalDocumentId: $fiscalDocument !== null ? (string) $fiscalDocument->id : null,
            );
        }
    }

    /**
     * @return Collection<int, AgentAutomation>
     */
    private function automationsForEvent(string $eventKey): Collection
    {
        if (! Schema::hasTable('agent_automations')) {
            return collect();
        }

        return AgentAutomation::query()
            ->where('enabled', true)
            ->get()
            ->filter(function (AgentAutomation $automation) use ($eventKey): bool {
                $events = $automation->trigger_config['events'] ?? [];

                return in_array($eventKey, $events, true);
            });
    }

    private function commercialScopeForType(CommercialDocumentType $type): string
    {
        $map = [
            CommercialDocumentType::Sale->value => 'sale',
            CommercialDocumentType::Rental->value => 'rental',
            CommercialDocumentType::Ticket->value => 'ticket',
            CommercialDocumentType::ServiceOrder->value => 'service_order',
            CommercialDocumentType::PurchaseOrder->value => 'purchase_order',
            CommercialDocumentType::PurchaseQuote->value => 'purchase_quote',
            CommercialDocumentType::SaleReturn->value => 'sale_return',
        ];

        return $map[$type->value] ?? 'commercial_document';
    }

    /**
     * @return list<string>
     */
    private function legacyCommercialEvents(CommercialDocumentType $type, string $action): array
    {
        if ($action === 'deleted') {
            return match ($type) {
                CommercialDocumentType::Sale => ['commercial.sale.deleted'],
                CommercialDocumentType::Rental => ['commercial.rental.deleted'],
                CommercialDocumentType::Ticket => ['ticket.deleted'],
                default => [],
            };
        }

        $suffix = $action === 'created' ? 'created' : 'updated';

        return match ($type) {
            CommercialDocumentType::Sale => ["commercial.sale.{$suffix}"],
            CommercialDocumentType::Rental => ["commercial.rental.{$suffix}"],
            CommercialDocumentType::Ticket => $action === 'created' ? ['ticket.created'] : [],
            default => [],
        };
    }
}
