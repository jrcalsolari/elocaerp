<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Models\ActivationProject;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait EnsuresActivationProjectMutable
{
    protected function ensureActivationProjectMutable(?ActivationProject $project): void
    {
        if ($project !== null && $project->import_committed_at !== null) {
            throw new HttpException(403, 'Projeto importado — somente leitura (RN-ATV-FIS-13).');
        }
    }
}
