<?php

namespace App\Support\Status\Handlers;

use App\Services\Asset\AssetService;
use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

class AssetStatusHandler implements StatusBaseHandler
{
    public function __construct(private readonly AssetService $service) {}

    public function changeBase(Model $record, string $toBase): Model
    {
        return $this->service->transition($record, $toBase);
    }
}
