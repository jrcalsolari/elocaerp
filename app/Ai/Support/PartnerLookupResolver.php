<?php

namespace App\Ai\Support;

use App\Enums\EntityType;
use App\Models\CustomFieldDefinition;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\User;
use App\Services\CustomField\CustomFieldService;
use App\Services\Status\StatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PartnerLookupResolver
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{payload: array<string, mixed>, unresolved: array<int, string>}
     */
    public function resolve(array $payload): array
    {
        $unresolved = [];

        if (isset($payload['partner_origin']) && ! isset($payload['partner_origin_id'])) {
            $id = $this->resolveOrigin((string) $payload['partner_origin']);
            if ($id) {
                $payload['partner_origin_id'] = $id;
            } else {
                $unresolved[] = 'Origem / canal: '.$payload['partner_origin'];
            }
            unset($payload['partner_origin']);
        }

        if (isset($payload['partner_classification']) && ! isset($payload['partner_classification_id'])) {
            $id = $this->resolveClassification((string) $payload['partner_classification']);
            if ($id) {
                $payload['partner_classification_id'] = $id;
            } else {
                $unresolved[] = 'Classificação: '.$payload['partner_classification'];
            }
            unset($payload['partner_classification']);
        }

        if (isset($payload['commercial_responsible']) && ! isset($payload['commercial_responsible_id'])) {
            $id = $this->resolveUser((string) $payload['commercial_responsible']);
            if ($id) {
                $payload['commercial_responsible_id'] = $id;
            } else {
                $unresolved[] = 'Vendedor responsável: '.$payload['commercial_responsible'];
            }
            unset($payload['commercial_responsible']);
        }

        if (isset($payload['custom_fields']) && is_array($payload['custom_fields'])) {
            $payload['custom_fields'] = $this->resolveCustomFields($payload['custom_fields'], $unresolved);
        }

        return ['payload' => $payload, 'unresolved' => $unresolved];
    }

    /**
     * @param  array<string, mixed>  $lookups
     * @return array{payload: array<string, mixed>, unresolved: array<int, string>}
     */
    public function resolveFromToolInput(array $lookups): array
    {
        $payload = [];

        foreach ($lookups as $field => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            match ($field) {
                'partner_origin', 'origin' => $payload['partner_origin'] = $value,
                'partner_classification', 'classification' => $payload['partner_classification'] = $value,
                'commercial_responsible', 'seller' => $payload['commercial_responsible'] = $value,
                default => $payload[$field] = $value,
            };
        }

        return $this->resolve($payload);
    }

    public function resolveOrigin(string $name): ?string
    {
        return $this->resolveByName(PartnerOrigin::query()->where('active', true), $name);
    }

    public function resolveClassification(string $name): ?string
    {
        return $this->resolveByName(PartnerClassification::query()->where('active', true), $name);
    }

    public function resolveUser(string $name): ?string
    {
        return $this->resolveByName(User::query(), $name);
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function resolveByName($query, string $name): ?string
    {
        $normalized = trim($name);

        if ($normalized === '') {
            return null;
        }

        $exact = (clone $query)->where('name', $normalized)->value('id');

        if ($exact) {
            return (string) $exact;
        }

        $like = (clone $query)->where('name', 'like', '%'.$normalized.'%')->value('id');

        return $like ? (string) $like : null;
    }

    /**
     * @param  array<string, mixed>  $customFields
     * @param  array<int, string>  $unresolved
     * @return array<string, mixed>
     */
    private function resolveCustomFields(array $customFields, array &$unresolved): array
    {
        $definitions = app(CustomFieldService::class)->getDefinitions(EntityType::Partner)->keyBy('key');
        $resolved = [];

        foreach ($customFields as $key => $value) {
            $definition = $definitions->get($key)
                ?? $definitions->first(fn (CustomFieldDefinition $item) => Str::lower($item->label) === Str::lower((string) $key));

            if (! $definition) {
                $unresolved[] = 'Campo extra: '.$key;

                continue;
            }

            if ($definition->type === 'select' && is_string($value)) {
                $options = collect($definition->options ?? []);
                $match = $options->first(fn ($option) => Str::lower((string) $option) === Str::lower($value)
                    || Str::contains(Str::lower((string) $option), Str::lower($value)));

                $resolved[$definition->key] = $match ?? $value;

                continue;
            }

            $resolved[$definition->key] = $value;
        }

        return $resolved;
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public function statusOptions(): array
    {
        return collect(app(StatusService::class)->getDefinitions(EntityType::Partner))
            ->map(fn ($item) => ['id' => $item['key'] ?? $item['id'] ?? '', 'name' => $item['label'] ?? $item['name'] ?? ''])
            ->filter(fn ($item) => $item['id'] !== '')
            ->values()
            ->all();
    }
}
