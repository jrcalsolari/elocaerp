<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Services\Form\FormRequiredFieldService;

trait InteractsWithFormRequiredFields
{
    /**
     * @return array{requiredFields: list<string>, requiredFieldMeta: list<array<string, mixed>>, requiredFieldEntity: string}
     */
    protected function formRequiredFieldProps(EntityType $entity, FormRequiredScope $scope): array
    {
        $service = app(FormRequiredFieldService::class);

        return [
            'requiredFields' => $service->resolvedKeys($entity, $scope),
            'requiredFieldMeta' => $service->resolvedMeta($entity, $scope),
            'requiredFieldEntity' => $this->requiredFieldTourEntityKey($entity),
        ];
    }

    protected function requiredFieldTourEntityKey(EntityType $entity): string
    {
        return match ($entity) {
            EntityType::CommercialDocument => 'commercial_document',
            default => $entity->value,
        };
    }
}
