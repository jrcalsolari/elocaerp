<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Services\Notifications\UserNotifier;
use App\Support\Automation\AgentObserveDelivery;

final class AutomationAgentObserveDeliveryService
{
    public const EVENT_KEY = 'automation.agent.delivery';

    public function __construct(
        private readonly UserNotifier $notifier,
    ) {}

    public function deliverIfConfigured(Agent $agent, string $summary): void
    {
        if ($agent->autonomy !== AgentAutonomy::Observe) {
            return;
        }

        $config = is_array($agent->observe_delivery) ? $agent->observe_delivery : null;

        if (! AgentObserveDelivery::isDeliveryEnabled($config)) {
            return;
        }

        $summary = trim($summary);
        if ($summary === '') {
            return;
        }

        $audience = AgentObserveDelivery::sanitizeAudience((string) ($config['audience'] ?? 'team'));
        $audienceLabel = AgentObserveDelivery::audienceLabel($audience);
        $channels = AgentObserveDelivery::sanitizeChannels(
            is_array($config['channels'] ?? null) ? $config['channels'] : [],
        );

        $title = "Automação — {$agent->name}";
        $body = "{$audienceLabel}: {$summary}";
        $url = route('automation.agents.index', [
            'diary_agent' => $agent->id,
        ]);

        $this->notifier->dispatch(
            self::EVENT_KEY,
            $title,
            $body,
            $url,
            actorUserId: null,
            channels: $channels,
        );
    }
}
