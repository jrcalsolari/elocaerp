<?php

namespace App\Listeners;

use App\Construtor\Schema\ConstrutorSchemaMigrationRunner;
use Stancl\Tenancy\Events\DatabaseMigrated;

class RunConstrutorSchemaMigrations
{
    public function __construct(
        private readonly ConstrutorSchemaMigrationRunner $migrationRunner,
    ) {}

    public function handle(DatabaseMigrated $event): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if (app()->runningUnitTests()) {
            return;
        }

        $this->migrationRunner->runPending();
    }
}
