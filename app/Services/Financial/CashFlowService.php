<?php

namespace App\Services\Financial;

use App\Models\CashFlowEntry;

class CashFlowService
{
    public function record(array $data): CashFlowEntry
    {
        return CashFlowEntry::query()->create($data);
    }
}
