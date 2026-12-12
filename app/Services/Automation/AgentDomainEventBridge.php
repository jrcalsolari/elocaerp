<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Models\CommercialDocument;

final class AgentDomainEventBridge
{
    public function __construct(
        private readonly AgentTriggerService $triggers,
    ) {}

    public function fire(string $eventKey, ?CommercialDocument $document = null): void
    {
        $this->triggers->dispatchDomainEvent($eventKey, $document);
    }
}
