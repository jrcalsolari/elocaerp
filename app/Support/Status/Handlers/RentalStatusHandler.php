<?php

namespace App\Support\Status\Handlers;

use App\Services\Commercial\RentalStateMachine;
use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

class RentalStatusHandler implements StatusBaseHandler
{
    public function __construct(private readonly RentalStateMachine $machine) {}

    public function changeBase(Model $record, string $toBase): Model
    {
        return $this->machine->transition($record, $toBase);
    }
}
