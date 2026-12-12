<?php

namespace App\Services\Ai\Actions;

use App\Enums\PartnerType;
use App\Services\Partner\PartnerService;

class CreatePartnerAction
{
    public function execute(array $params = []): mixed
    {
        $type = $params['type'] ?? PartnerType::Pj;
        if (is_string($type)) {
            $type = PartnerType::tryFrom($type) ?? PartnerType::Pj;
        }

        $partner = app(PartnerService::class)->create(array_merge([
            'type' => $type,
            'name' => 'Parceiro IA',
            'is_client' => true,
            'status' => 'active',
        ], $params));

        return [
            'id' => $partner->id,
            'uuid' => $partner->uuid,
            'name' => $partner->name,
        ];
    }
}
