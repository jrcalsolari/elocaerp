<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Notifications\UserNotifier;

final class AutomationFlowNotificationService
{
    public function __construct(
        private readonly UserNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $notifyConfig
     */
    public function dispatchFromFlowNode(
        Agent $agent,
        array $notifyConfig,
        ?CommercialDocument $document = null,
        ?FinancialTitle $financialTitle = null,
    ): string {
        $audience = (string) ($notifyConfig['audience'] ?? 'owner');
        $custom = trim((string) ($notifyConfig['message'] ?? ''));

        $title = "Automação — {$agent->name}";
        $body = $custom !== ''
            ? $custom
            : self::defaultBody($audience, $document, $financialTitle);

        $url = route('automation.agents.index');

        $eventKey = match ($audience) {
            'fiscal' => 'automation.notify.fiscal',
            'commercial' => 'automation.notify.commercial',
            'team' => 'automation.notify.team',
            default => 'automation.notify.owner',
        };

        $this->notifier->dispatch($eventKey, $title, $body, $url);

        return "Aviso in-app ({$audience})";
    }

    private static function defaultBody(
        string $audience,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle = null,
    ): string {
        $ref = $financialTitle !== null
            ? "título {$financialTitle->description}"
            : ($document?->number ? "registro {$document->number}" : 'um ciclo agendado');

        return match ($audience) {
            'fiscal' => "O cargo automático agiu sobre {$ref} (área fiscal).",
            'commercial' => "O cargo automático agiu sobre {$ref} (comercial).",
            'team' => "O cargo automático agiu sobre {$ref} (time).",
            default => "O cargo automático concluiu uma etapa em {$ref}.",
        };
    }
}
