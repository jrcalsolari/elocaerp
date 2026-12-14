<?php

namespace App\Support\Status\Handlers;

use App\Enums\FieldVisitStatus;
use App\Services\Field\FieldVisitService;
use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

/**
 * Visita de campo: exigências de conclusão, SLA, ordem da agenda e pós-conclusão.
 */
class FieldVisitStatusHandler implements StatusBaseHandler
{
    public function __construct(private readonly FieldVisitService $service) {}

    public function changeBase(Model $record, string $toBase): Model
    {
        return $this->service->transition($record, FieldVisitStatus::from($toBase), auth()->user());
    }
}
