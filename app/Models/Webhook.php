<?php

namespace App\Models;

use App\Enums\WebhookEvent;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class Webhook extends Model
{
    protected $hidden = [
        'secret',
    ];

    protected $appends = [
        'has_secret',
        'event_label',
        'events_summary',
    ];

    protected $fillable = [
        'uuid',
        'url',
        'event',
        'events',
        'secret',
        'active',
        'last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'active' => 'boolean',
            'last_triggered_at' => 'datetime',
        ];
    }

    protected function hasSecret(): Attribute
    {
        return Attribute::get(fn () => filled($this->attributes['secret'] ?? null));
    }

    protected function eventLabel(): Attribute
    {
        return Attribute::get(
            fn () => WebhookEvent::tryFrom((string) $this->event)?->label() ?? $this->event,
        );
    }

    protected function eventsSummary(): Attribute
    {
        return Attribute::get(function () {
            $events = $this->resolvedEvents();
            $labels = array_values(array_filter(array_map(
                fn (string $value) => WebhookEvent::tryFrom($value)?->label() ?? $value,
                $events,
            )));

            if ($labels === []) {
                return '—';
            }

            if (count($labels) === 1) {
                return $labels[0];
            }

            return $labels[0].' +'.(count($labels) - 1);
        });
    }

    /**
     * @return list<string>
     */
    public function resolvedEvents(): array
    {
        $events = $this->events;

        if (is_array($events) && $events !== []) {
            return array_values($events);
        }

        return filled($this->event) ? [(string) $this->event] : [];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }
}
