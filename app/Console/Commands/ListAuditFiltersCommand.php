<?php

namespace App\Console\Commands;

use App\Support\Http\ListFilterColumnParity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('list:audit-filters')]
#[Description('Lista gaps entre colunas de export e campos TQL das listagens')]
class ListAuditFiltersCommand extends Command
{
    public function handle(): int
    {
        $gaps = ListFilterColumnParity::gaps();

        if ($gaps === []) {
            $this->info('Nenhum gap encontrado entre export e TQL.');

            return self::SUCCESS;
        }

        $this->warn(count($gaps).' gap(s) encontrado(s):');

        foreach ($gaps as $gap) {
            $this->line(sprintf('  [%s] %s — %s', $gap['module'], $gap['column'], $gap['message']));
        }

        return self::FAILURE;
    }
}
