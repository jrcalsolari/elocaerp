<?php

namespace App\Services\Ai\Actions;

use App\Services\Commercial\AvailabilityService;

class CheckAvailabilityAction
{
    public function execute(array $params = []): mixed
    {
        return app(AvailabilityService::class)->check($params['product_id'] ?? 0, $params['start_date'] ?? now()->toDateString(), $params['end_date'] ?? now()->addDay()->toDateString());
    }
}
