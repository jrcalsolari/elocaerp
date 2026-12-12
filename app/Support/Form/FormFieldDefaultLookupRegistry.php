<?php

namespace App\Support\Form;

use App\Enums\EntityType;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\User;
use App\Services\Status\StatusService;

final class FormFieldDefaultLookupRegistry
{
    public function __construct(
        private readonly StatusService $statuses,
    ) {}

    /**
     * @return list<array{id: string, label: string}>
     */
    public function options(string $lookupKey): array
    {
        return match ($lookupKey) {
            'partner_origins' => PartnerOrigin::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($row) => ['id' => (string) $row->id, 'label' => $row->name])
                ->values()
                ->all(),
            'partner_classifications' => PartnerClassification::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($row) => ['id' => (string) $row->id, 'label' => $row->name])
                ->values()
                ->all(),
            'commercial_responsibles' => User::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($row) => ['id' => (string) $row->id, 'label' => $row->name])
                ->values()
                ->all(),
            'partner_status' => collect($this->statuses->getDefinitions(EntityType::Partner))
                ->map(function ($def) {
                    if (is_array($def)) {
                        return ['id' => (string) $def['key'], 'label' => (string) $def['label']];
                    }

                    return ['id' => (string) $def->key, 'label' => (string) $def->label];
                })
                ->values()
                ->all(),
            default => [],
        };
    }

    public function isValidLookupValue(string $lookupKey, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        $id = (string) $value;

        return collect($this->options($lookupKey))
            ->contains(fn (array $option) => $option['id'] === $id);
    }
}
