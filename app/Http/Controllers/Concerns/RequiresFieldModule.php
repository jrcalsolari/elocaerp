<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Field\FieldModuleRegistry;

trait RequiresFieldModule
{
    protected function requireFieldModule(string $moduleKey): void
    {
        if (! app(FieldModuleRegistry::class)->isEnabled($moduleKey)) {
            abort(403, 'Módulo Field Service não contratado para esta empresa.');
        }
    }
}
