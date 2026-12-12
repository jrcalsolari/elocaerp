<?php

namespace App\Http\Requests\Concerns;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Services\Form\FormRequiredFieldService;

trait MergesTenantRequiredFields
{
    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function mergeTenantRequiredFields(array $rules, EntityType $entity, FormRequiredScope $scope): array
    {
        return app(FormRequiredFieldService::class)->mergeRequired($rules, $entity, $scope);
    }
}
