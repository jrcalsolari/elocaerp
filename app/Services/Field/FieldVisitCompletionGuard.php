<?php

namespace App\Services\Field;

use App\Models\FieldFormTemplate;
use App\Models\FieldVisit;
use App\Support\Field\FieldVisitMobileCompletionChecklist;
use InvalidArgumentException;

class FieldVisitCompletionGuard
{
    public function assertCanComplete(FieldVisit $visit): void
    {
        $templates = FieldFormTemplate::query()
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get();

        $checklist = FieldVisitMobileCompletionChecklist::build($visit, $templates);

        $missing = collect($checklist)
            ->filter(fn (array $item) => ($item['required'] ?? false) && ! ($item['done'] ?? false))
            ->pluck('label')
            ->all();

        if ($missing !== []) {
            throw new InvalidArgumentException(
                'Não é possível concluir: '.implode(', ', $missing).'.',
            );
        }
    }
}
