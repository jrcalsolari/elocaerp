<?php

namespace App\Services\Field;

use App\Models\FieldPending;

class FieldPendingService
{
    public function resolve(FieldPending $pending): FieldPending
    {
        $pending->update([
            'status' => 'resolved',
            'resolved_at' => now(),
        ]);

        return $pending->fresh();
    }
}
