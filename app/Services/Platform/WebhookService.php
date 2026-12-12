<?php

namespace App\Services\Platform;

use App\Models\Webhook;

class WebhookService
{
    /**
     * @param  array{url: string, events: list<string>, secret?: string|null, active?: bool}  $data
     */
    public function create(array $data): Webhook
    {
        $events = $this->normalizeEvents($data['events'] ?? []);

        return Webhook::query()->create([
            'url' => $data['url'],
            'events' => $events,
            'event' => $events[0],
            'secret' => filled($data['secret'] ?? null) ? $data['secret'] : null,
            'active' => $data['active'] ?? true,
        ]);
    }

    /**
     * @param  array{url: string, events: list<string>, secret?: string|null, active?: bool}  $data
     */
    public function update(Webhook $webhook, array $data): Webhook
    {
        $events = $this->normalizeEvents($data['events'] ?? $webhook->resolvedEvents());

        $payload = [
            'url' => $data['url'],
            'events' => $events,
            'event' => $events[0],
            'active' => $data['active'] ?? $webhook->active,
        ];

        if (filled($data['secret'] ?? null)) {
            $payload['secret'] = $data['secret'];
        }

        $webhook->update($payload);

        return $webhook->fresh();
    }

    /**
     * @param  list<string>  $events
     * @return list<string>
     */
    private function normalizeEvents(array $events): array
    {
        return array_values(array_unique(array_filter($events, fn ($event) => filled($event))));
    }
}
