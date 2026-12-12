<?php

namespace App\Services\Ai\Actions;

use App\Services\Commercial\QuotationService;

class CreateQuotationAction
{
    public function execute(array $params = []): mixed
    {
        return app(QuotationService::class)->create($params);
    }
}
